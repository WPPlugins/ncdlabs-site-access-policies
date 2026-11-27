<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Custom wp_wpapm_* tables; identifiers from TableNames only.

namespace WPAccessPolicyManager\Policy;

use WPAccessPolicyManager\Authorization\AuthzTree;
use WPAccessPolicyManager\Support\JsonColumn;
use WPAccessPolicyManager\Support\TableNames;

final class PolicyRepository implements PolicyListSource
{
    public function all(bool $enabledOnly = false): array
    {
        global $wpdb;
        $table = TableNames::policies();
        if ($enabledOnly) {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM %i WHERE status IN ('enabled','observe-only','scheduled') OR is_default = 1 ORDER BY is_default ASC, sort_order ASC, id ASC",
                    $table
                ),
                ARRAY_A
            );
        } else {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT * FROM %i ORDER BY is_default ASC, sort_order ASC, id ASC',
                    $table
                ),
                ARRAY_A
            );
        }

        return array_map([$this, 'hydrate'], $rows ?: []);
    }

    public function find(int $id): ?array
    {
        global $wpdb;
        $table = TableNames::policies();
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', $table, $id), ARRAY_A);

        return $row ? $this->hydrate($row) : null;
    }

    public function findByUuid(string $uuid): ?array
    {
        global $wpdb;
        $table = TableNames::policies();
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE uuid = %s', $table, $uuid), ARRAY_A);

        return $row ? $this->hydrate($row) : null;
    }

    /**
     * Policies that are disabled and whose re-enable time has elapsed.
     *
     * @return list<array<string, mixed>>
     */
    public function findDueForReenable(\DateTimeImmutable $now): array
    {
        global $wpdb;
        $table = TableNames::policies();
        $sql = $wpdb->prepare(
            "SELECT * FROM %i WHERE status = 'disabled' AND reenable_at IS NOT NULL AND reenable_at <= %s ORDER BY reenable_at ASC",
            $table,
            gmdate('Y-m-d H:i:s', $now->getTimestamp())
        );

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql from $wpdb->prepare() above.
        $rows = $wpdb->get_results($sql, ARRAY_A);

        return array_map([$this, 'hydrate'], $rows ?: []);
    }

    public function create(array $data): array
    {
        global $wpdb;
        $table = TableNames::policies();
        $now = current_time('mysql', true);
        $payload = $this->prepareForDb($data, $now, true);
        if ($wpdb->insert($table, $payload['data'], $payload['formats']) === false) {
            throw new \RuntimeException(__('Could not create the policy.', 'ncdlabs-site-access-policies'));
        }
        $id = (int) $wpdb->insert_id;
        $policy = $this->find($id);
        if ($policy) {
            $this->saveRevision($policy, (string) ($data['change_notes'] ?? 'Created'));
        }

        $this->bustCache();

        return $policy ?? [];
    }

    public function update(int $id, array $data): ?array
    {
        $existing = $this->find($id);
        if (! $existing) {
            return null;
        }

        if (! empty($existing['is_default']) && isset($data['is_default']) && ! $data['is_default']) {
            unset($data['is_default']);
        }

        global $wpdb;
        $table = TableNames::policies();
        $now = current_time('mysql', true);
        $payload = $this->prepareForDb(array_merge($existing, $data), $now, false);
        if ($wpdb->update($table, $payload['data'], ['id' => $id], $payload['formats'], ['%d']) === false) {
            throw new \RuntimeException(__('Could not update the policy.', 'ncdlabs-site-access-policies'));
        }
        $policy = $this->find($id);
        if ($policy) {
            $this->saveRevision($policy, (string) ($data['change_notes'] ?? 'Updated'));
        }
        $this->bustCache();

        return $policy;
    }

    public function delete(int $id): bool
    {
        $policy = $this->find($id);
        if (! $policy || ! empty($policy['is_default'])) {
            return false;
        }
        if (in_array((string) ($policy['status'] ?? ''), ['enabled', 'observe-only'], true)) {
            return false;
        }

        global $wpdb;
        $wpdb->delete(TableNames::policies(), ['id' => $id], ['%d']);
        $this->bustCache();

        return true;
    }

    /** @param list<int> $orderedIds */
    public function reorder(array $orderedIds): void
    {
        global $wpdb;
        $table = TableNames::policies();
        $policiesById = [];
        foreach ($this->all() as $policy) {
            $policiesById[(int) $policy['id']] = $policy;
        }
        $order = 0;
        foreach ($orderedIds as $id) {
            $id = (int) $id;
            $policy = $policiesById[$id] ?? null;
            if (! $policy || ! empty($policy['is_default'])) {
                continue;
            }
            $wpdb->update($table, ['sort_order' => $order++], ['id' => $id], ['%d'], ['%d']);
        }
        $this->bustCache();
    }

    public function revisions(int $policyId): array
    {
        global $wpdb;
        $table = TableNames::policyRevisions();

        return $wpdb->get_results(
            $wpdb->prepare('SELECT * FROM %i WHERE policy_id = %d ORDER BY revision_number DESC', $table, $policyId),
            ARRAY_A
        ) ?: [];
    }

    public function restoreRevision(int $policyId, int $revisionId): ?array
    {
        global $wpdb;
        $table = TableNames::policyRevisions();
        $row = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM %i WHERE id = %d AND policy_id = %d', $table, $revisionId, $policyId),
            ARRAY_A
        );

        if (! $row) {
            return null;
        }

        $snapshot = json_decode((string) $row['snapshot'], true);
        if (! is_array($snapshot)) {
            return null;
        }

        /* translators: %d: value */
        return $this->update($policyId, array_merge($snapshot, ['change_notes' => sprintf(__('Restored revision #%d', 'ncdlabs-site-access-policies'), (int) $row['revision_number'])]));
    }

    private function saveRevision(array $policy, string $notes): void
    {
        global $wpdb;
        $table = TableNames::policyRevisions();
        $max = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT MAX(revision_number) FROM %i WHERE policy_id = %d',
            $table,
            $policy['id']
        ));

        $wpdb->insert(
            $table,
            [
                'policy_id' => $policy['id'],
                'revision_number' => $max + 1,
                'snapshot' => wp_json_encode($policy),
                'change_notes' => $notes,
                'author_id' => get_current_user_id() ?: null,
                'created_at' => current_time('mysql', true),
            ],
            ['%d', '%d', '%s', '%s', '%d', '%s']
        );
    }

    private function prepareForDb(array $data, string $now, bool $creating): array
    {
        $methods = AuthzTree::ensureAuthMethodsForIdentity(
            is_array($data['auth_methods'] ?? null) ? $data['auth_methods'] : [],
            is_array($data['authz'] ?? null) ? $data['authz'] : ['mode' => 'default_deny']
        );
        $behavior = is_array($data['behavior'] ?? null) ? $data['behavior'] : [];
        $behavior = \WPAccessPolicyManager\Support\LoginUrl::ensureBehaviorLoginUrl($behavior, array_map('strval', $methods));

        $row = [
            'name' => (string) ($data['name'] ?? 'Untitled policy'),
            'status' => (string) ($data['status'] ?? 'draft'),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'scope_type' => (string) ($data['scope_type'] ?? 'entire_site'),
            'scope_value' => (string) ($data['scope_value'] ?? ''),
            'auth_methods' => JsonColumn::encode($methods),
            'auth_mode' => (string) ($data['auth_mode'] ?? 'any'),
            'password_id' => $this->nullablePositiveInt($data['password_id'] ?? null),
            'authz' => JsonColumn::encode(AuthzTree::normalizeAuthz(is_array($data['authz'] ?? null) ? $data['authz'] : ['mode' => 'default_deny'])),
            'behavior' => JsonColumn::encode($behavior),
            'observe_only' => ! empty($data['observe_only']) ? 1 : 0,
            // Schedule window is stored as UTC MySQL datetime (current_time(..., true)).
            'starts_at' => self::nullableUtcDatetime($data['starts_at'] ?? null),
            'ends_at' => self::nullableUtcDatetime($data['ends_at'] ?? null),
            'reenable_at' => self::nullableUtcDatetime($data['reenable_at'] ?? null),
            'reenable_status' => isset($data['reenable_status']) && $data['reenable_status'] !== ''
                ? (string) $data['reenable_status']
                : null,
            'updated_at' => $now,
            'updated_by' => get_current_user_id() ?: null,
        ];

        $formats = [
            '%s', // name
            '%s', // status
            '%d', // sort_order
            '%s', // scope_type
            '%s', // scope_value
            '%s', // auth_methods
            '%s', // auth_mode
            '%d', // password_id
            '%s', // authz
            '%s', // behavior
            '%d', // observe_only
            '%s', // starts_at
            '%s', // ends_at
            '%s', // reenable_at
            '%s', // reenable_status
            '%s', // updated_at
            '%d', // updated_by
        ];

        if ($creating) {
            $row = array_merge([
                'uuid' => wp_generate_uuid4(),
                'is_default' => ! empty($data['is_default']) ? 1 : 0,
                'created_at' => $now,
                'created_by' => get_current_user_id() ?: null,
            ], $row);
            array_unshift($formats, '%s', '%d', '%s', '%d');
        }

        return ['data' => $row, 'formats' => $formats];
    }

    private function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['is_default'] = (bool) $row['is_default'];
        $row['observe_only'] = (bool) ($row['observe_only'] ?? false);
        $row['sort_order'] = (int) $row['sort_order'];
        $row['auth_methods'] = JsonColumn::decodeArray((string) $row['auth_methods']);
        $row['password_id'] = isset($row['password_id']) && (int) $row['password_id'] > 0
            ? (int) $row['password_id']
            : null;
        $row['authz'] = AuthzTree::normalizeAuthz(JsonColumn::decodeArray((string) $row['authz']));
        $row['auth_methods'] = AuthzTree::ensureAuthMethodsForIdentity($row['auth_methods'], $row['authz']);
        $row['behavior'] = JsonColumn::decodeArray((string) $row['behavior']);
        $row['starts_at'] = isset($row['starts_at']) && $row['starts_at'] !== '' ? (string) $row['starts_at'] : null;
        $row['ends_at'] = isset($row['ends_at']) && $row['ends_at'] !== '' ? (string) $row['ends_at'] : null;
        $row['reenable_at'] = isset($row['reenable_at']) && $row['reenable_at'] !== '' ? (string) $row['reenable_at'] : null;
        $row['reenable_status'] = isset($row['reenable_status']) && $row['reenable_status'] !== ''
            ? (string) $row['reenable_status']
            : null;

        return $row;
    }

    /**
     * Normalize schedule fields to UTC MySQL datetime or null.
     */
    private static function nullableUtcDatetime(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value)) {
            return gmdate('Y-m-d H:i:s', (int) $value);
        }
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }
        // Accept ISO-8601 / MySQL; store as UTC wall-clock string.
        $ts = strtotime($raw);
        if ($ts === false) {
            return null;
        }

        return gmdate('Y-m-d H:i:s', $ts);
    }

    private function nullablePositiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '' || $value === false) {
            return null;
        }
        $id = (int) $value;

        return $id > 0 ? $id : null;
    }

    private function bustCache(): void
    {
        wp_cache_delete('wpapm_active_policies', 'wpapm');
        wp_cache_delete('wpapm_login_paths', 'wpapm');
        // Minute-keyed schedule-aware keys from ArrayPolicySnapshotRepository.
        $minute = gmdate('YmdHi');
        wp_cache_delete('wpapm_active_policies_' . $minute, 'wpapm');
        wp_cache_delete('wpapm_active_policies_' . gmdate('YmdHi', time() - 60), 'wpapm');
    }
}
