<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Custom wp_wpapm_* tables; identifiers from TableNames only.

namespace WPAccessPolicyManager\Auth;

use WPAccessPolicyManager\Support\TableNames;

/**
 * Shared-password vault. Credentials are never bound as password→policy;
 * policies optionally reference one vault password via policies.password_id.
 */
final class PasswordService
{
    public function list(): array
    {
        global $wpdb;
        $table = TableNames::passwords();
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, uuid, name, status, expires_at, last_used_at, created_at FROM %i WHERE status <> 'revoked' ORDER BY id DESC",
                $table
            ),
            ARRAY_A
        );

        $usage = $this->policyUsageByPasswordId();

        return array_map(static function (array $row) use ($usage): array {
            $id = (int) $row['id'];
            $row['id'] = $id;
            $row['configured'] = true;
            $row['policies'] = $usage[$id] ?? [];
            $row['policy_ids'] = array_map(static fn (array $p): int => (int) $p['id'], $row['policies']);

            return $row;
        }, $rows ?: []);
    }

    public function find(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        global $wpdb;
        $table = TableNames::passwords();
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT id, uuid, name, status, expires_at, last_used_at, created_at FROM %i WHERE id = %d',
            $table,
            $id
        ), ARRAY_A);

        if (! $row) {
            return null;
        }

        $row['id'] = (int) $row['id'];
        $row['configured'] = true;
        $usage = $this->policyUsageByPasswordId();
        $row['policies'] = $usage[$row['id']] ?? [];
        $row['policy_ids'] = array_map(static fn (array $p): int => (int) $p['id'], $row['policies']);

        return $row;
    }

    public function create(array $data): array
    {
        $password = (string) ($data['password'] ?? '');
        if (strlen($password) < 8) {
            throw new \InvalidArgumentException(__('Password must be at least 8 characters.', 'ncdlabs-site-access-policies'));
        }

        $name = sanitize_text_field((string) ($data['name'] ?? __('Password', 'ncdlabs-site-access-policies')));
        if ($name === '') {
            $name = __('Password', 'ncdlabs-site-access-policies');
        }

        global $wpdb;
        $now = current_time('mysql', true);
        $inserted = $wpdb->insert(
            TableNames::passwords(),
            [
                'uuid' => wp_generate_uuid4(),
                'name' => $name,
                'password_hash' => wp_hash_password($password),
                'status' => (string) ($data['status'] ?? 'enabled'),
                'policy_id' => null,
                'group_id' => isset($data['group_id']) ? (int) $data['group_id'] : null,
                'expires_at' => $this->normalizeExpiration($data['expires_at'] ?? null),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s']
        );
        if ($inserted === false) {
            throw new \RuntimeException(__('Could not create the password credential.', 'ncdlabs-site-access-policies'));
        }

        $id = (int) $wpdb->insert_id;
        $policyIds = $this->normalizePolicyIds($data['policy_ids'] ?? []);
        if ($policyIds !== []) {
            $this->assignToPolicies($id, $policyIds);
        }

        return $this->find($id) ?? ['id' => $id, 'configured' => true, 'policies' => [], 'policy_ids' => []];
    }

    /**
     * Replace the set of policies that use this vault password.
     * Each policy keeps only one password_id (last assign wins).
     *
     * @param list<int> $policyIds
     */
    public function assignToPolicies(int $passwordId, array $policyIds): void
    {
        if ($passwordId <= 0 || ! $this->find($passwordId)) {
            throw new \InvalidArgumentException(__('Password not found.', 'ncdlabs-site-access-policies'));
        }

        $policyIds = $this->normalizePolicyIds($policyIds);
        global $wpdb;
        $policies = TableNames::policies();

        $currently = $wpdb->get_col($wpdb->prepare(
            'SELECT id FROM %i WHERE password_id = %d',
            $policies,
            $passwordId
        ));

        $removedPolicyIds = array_values(array_filter(
            array_map('intval', $currently ?: []),
            static fn (int $id): bool => ! in_array($id, $policyIds, true)
        ));
        if ($removedPolicyIds !== []) {
            $placeholders = implode(', ', array_fill(0, count($removedPolicyIds), '%d'));
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The IN list contains only generated %d placeholders.
            $wpdb->query($wpdb->prepare(
                "UPDATE %i SET password_id = NULL, updated_at = %s WHERE id IN ({$placeholders})",
                $policies,
                current_time('mysql', true),
                ...$removedPolicyIds
            ));
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        }

        if ($policyIds !== []) {
            $placeholders = implode(', ', array_fill(0, count($policyIds), '%d'));
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The IN list contains only generated %d placeholders.
            $wpdb->query($wpdb->prepare(
                "UPDATE %i SET password_id = %d, updated_at = %s WHERE id IN ({$placeholders})",
                $policies,
                $passwordId,
                current_time('mysql', true),
                ...$policyIds
            ));
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        }

        wp_cache_delete('wpapm_active_policies', 'wpapm');
    }

    public function rotate(int $id, string $newPassword, bool $revokeSessions = true, ?string $expiresAt = null): void
    {
        if (strlen($newPassword) < 8) {
            throw new \InvalidArgumentException(__('Password must be at least 8 characters.', 'ncdlabs-site-access-policies'));
        }

        global $wpdb;
        $data = [
            'password_hash' => wp_hash_password($newPassword),
            'updated_at' => current_time('mysql', true),
            'status' => 'enabled',
        ];
        $formats = ['%s', '%s', '%s'];
        if ($expiresAt !== null) {
            $data['expires_at'] = $this->normalizeExpiration($expiresAt);
            $formats[] = '%s';
        }

        $updated = $wpdb->update(
            TableNames::passwords(),
            $data,
            ['id' => $id],
            $formats,
            ['%d']
        );
        if ($updated === false) {
            throw new \RuntimeException(__('Could not rotate the password credential.', 'ncdlabs-site-access-policies'));
        }

        if ($revokeSessions) {
            do_action('wpapm_password_rotated', $id);
        }
    }

    public function setExpiration(int $id, ?string $expiresAt): void
    {
        global $wpdb;
        if ($wpdb->update(
            TableNames::passwords(),
            [
                'expires_at' => $this->normalizeExpiration($expiresAt),
                'updated_at' => current_time('mysql', true),
            ],
            ['id' => $id],
            ['%s', '%s'],
            ['%d']
        ) === false) {
            throw new \RuntimeException(__('Could not update password expiration.', 'ncdlabs-site-access-policies'));
        }
    }

    private function normalizeExpiration(mixed $expiresAt): ?string
    {
        if ($expiresAt === null || $expiresAt === '') {
            return null;
        }

        if (! is_string($expiresAt)) {
            throw new \InvalidArgumentException(__('Expiration date is invalid.', 'ncdlabs-site-access-policies'));
        }

        $expiresAt = sanitize_text_field($expiresAt);
        foreach (['!Y-m-d', '!Y-m-d H:i:s'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $expiresAt);
            $errors = \DateTimeImmutable::getLastErrors();
            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $date->format('Y-m-d H:i:s');
            }
        }

        throw new \InvalidArgumentException(__('Expiration date is invalid.', 'ncdlabs-site-access-policies'));
    }

    public function revoke(int $id): void
    {
        if ($id <= 0 || ! $this->find($id)) {
            throw new \InvalidArgumentException(__('Password not found.', 'ncdlabs-site-access-policies'));
        }

        // Drop policy links so challenges do not target a dead credential.
        $this->assignToPolicies($id, []);

        global $wpdb;
        if ($wpdb->update(
            TableNames::passwords(),
            ['status' => 'revoked', 'updated_at' => current_time('mysql', true)],
            ['id' => $id],
            ['%s', '%s'],
            ['%d']
        ) === false) {
            throw new \RuntimeException(__('Could not revoke the password credential.', 'ncdlabs-site-access-policies'));
        }
        do_action('wpapm_password_rotated', $id);
    }

    /**
     * Verify a challenge against the single optional vault password linked to the policy.
     *
     * @return array{id: int, uuid: string, name: string}|null
     */
    public function verify(string $password, ?int $policyId = null): ?array
    {
        if ($policyId === null || $policyId <= 0 || $password === '') {
            return null;
        }

        global $wpdb;
        $policies = TableNames::policies();
        $passwordId = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT password_id FROM %i WHERE id = %d',
            $policies,
            $policyId
        ));

        if ($passwordId <= 0) {
            return null;
        }

        $table = TableNames::passwords();
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM %i WHERE id = %d AND status = 'enabled'",
            $table,
            $passwordId
        ), ARRAY_A);

        if (! $row) {
            return null;
        }

        if (! empty($row['expires_at']) && strtotime((string) $row['expires_at']) < time()) {
            return null;
        }

        if (! wp_check_password($password, (string) $row['password_hash'])) {
            return null;
        }

        $wpdb->update(
            $table,
            ['last_used_at' => current_time('mysql', true)],
            ['id' => $passwordId],
            ['%s'],
            ['%d']
        );

        return [
            'id' => $passwordId,
            'uuid' => (string) $row['uuid'],
            'name' => (string) $row['name'],
        ];
    }

    /**
     * @return array<int, list<array{id: int, name: string}>>
     */
    private function policyUsageByPasswordId(): array
    {
        global $wpdb;
        $policies = TableNames::policies();
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT id, name, password_id FROM %i WHERE password_id IS NOT NULL ORDER BY sort_order ASC, id ASC',
                $policies
            ),
            ARRAY_A
        );

        $map = [];
        foreach ($rows ?: [] as $row) {
            $passwordId = (int) ($row['password_id'] ?? 0);
            if ($passwordId <= 0) {
                continue;
            }
            $map[$passwordId][] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
            ];
        }

        return $map;
    }

    /**
     * @param mixed $raw
     * @return list<int>
     */
    private function normalizePolicyIds($raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $ids = [];
        foreach ($raw as $value) {
            $id = (int) $value;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }
}
