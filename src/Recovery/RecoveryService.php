<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Custom wp_wpapm_* tables; identifiers from TableNames only.

namespace WPAccessPolicyManager\Recovery;

use WPAccessPolicyManager\Support\TableNames;

final class RecoveryService
{
    public function generateRecoveryCodes(int $count = 8): array
    {
        $codes = [];
        global $wpdb;
        $table = TableNames::recovery();
        $now = current_time('mysql', true);
        $insertedIds = [];

        for ($i = 0; $i < $count; $i++) {
            $code = strtoupper(wp_generate_password(10, false, false));
            $codes[] = $code;
            $inserted = $wpdb->insert($table, [
                'uuid' => wp_generate_uuid4(),
                'recovery_type' => 'recovery_code',
                'code_hash' => wp_hash_password($code),
                'status' => 'enabled',
                'created_at' => $now,
            ]);
            if ($inserted === false) {
                foreach ($insertedIds as $id) {
                    $wpdb->delete($table, ['id' => $id], ['%d']);
                }
                throw new \RuntimeException(__('Could not generate recovery codes. No codes were saved.', 'ncdlabs-site-access-policies'));
            }
            $insertedIds[] = (int) $wpdb->insert_id;
        }

        return $codes;
    }

    public function createBreakGlass(): array
    {
        $token = bin2hex(random_bytes(24));
        global $wpdb;
        $inserted = $wpdb->insert(TableNames::recovery(), [
            'uuid' => wp_generate_uuid4(),
            'recovery_type' => 'break_glass',
            'token_hash' => hash('sha256', $token),
            'status' => 'disabled',
            'metadata' => wp_json_encode(['label' => __('Break-glass recovery', 'ncdlabs-site-access-policies')]),
            'created_at' => current_time('mysql', true),
        ]);
        if ($inserted === false) {
            throw new \RuntimeException(__('Could not create a break-glass credential.', 'ncdlabs-site-access-policies'));
        }

        return [
            'id' => (int) $wpdb->insert_id,
            'token' => $token,
            'status' => 'disabled',
            'guidance' => __('Store this token offline. Enable it only for emergency recovery.', 'ncdlabs-site-access-policies'),
        ];
    }

    public function setBreakGlassStatus(int $id, string $status): bool
    {
        if (! in_array($status, ['enabled', 'disabled'], true)) {
            throw new \InvalidArgumentException(__('Invalid break-glass status.', 'ncdlabs-site-access-policies'));
        }

        global $wpdb;
        $table = TableNames::recovery();
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id FROM %i WHERE id = %d AND recovery_type = 'break_glass'",
            $table,
            $id
        ), ARRAY_A);

        if (! $row) {
            return false;
        }

        if ($wpdb->update($table, ['status' => $status], ['id' => $id], ['%s'], ['%d']) === false) {
            throw new \RuntimeException(__('Could not update the break-glass credential.', 'ncdlabs-site-access-policies'));
        }

        return true;
    }

    public function consumeCode(string $code): bool
    {
        global $wpdb;
        $table = TableNames::recovery();
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE recovery_type = 'recovery_code' AND status = 'enabled'",
                $table
            ),
            ARRAY_A
        );
        foreach ($rows ?: [] as $row) {
            if (wp_check_password($code, (string) $row['code_hash'])) {
                $updated = $wpdb->update($table, [
                    'status' => 'used',
                    'used_at' => current_time('mysql', true),
                ], ['id' => (int) $row['id'], 'status' => 'enabled'], ['%s', '%s'], ['%d', '%s']);

                return $updated === 1;
            }
        }

        // Also accept an enabled break-glass token via the same entry point.
        return $this->consumeBreakGlass($code);
    }

    public function consumeBreakGlass(string $token): bool
    {
        if ($token === '') {
            return false;
        }

        global $wpdb;
        $table = TableNames::recovery();
        $hash = hash('sha256', $token);
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM %i WHERE recovery_type = 'break_glass' AND status = 'enabled' AND token_hash = %s",
            $table,
            $hash
        ), ARRAY_A);

        if (! $row) {
            return false;
        }

        $updated = $wpdb->update($table, [
            'status' => 'used',
            'used_at' => current_time('mysql', true),
        ], ['id' => (int) $row['id'], 'status' => 'enabled'], ['%s', '%s'], ['%d', '%s']);

        return $updated === 1;
    }

    public function list(): array
    {
        global $wpdb;
        $table = TableNames::recovery();
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT id, uuid, recovery_type, status, used_at, created_at, metadata FROM %i ORDER BY id DESC LIMIT 200',
                $table
            ),
            ARRAY_A
        );

        return array_map(static function (array $row): array {
            $row['id'] = (int) $row['id'];
            $meta = json_decode((string) ($row['metadata'] ?? ''), true);
            $row['metadata'] = is_array($meta) ? $meta : [];
            unset($row['code_hash'], $row['token_hash']);

            return $row;
        }, $rows ?: []);
    }

    public function readiness(): array
    {
        global $wpdb;
        $table = TableNames::recovery();
        $codes = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE recovery_type = 'recovery_code' AND status = 'enabled'",
            $table
        ));
        $breakGlass = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE recovery_type = 'break_glass'",
            $table
        ));
        $breakGlassEnabled = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE recovery_type = 'break_glass' AND status = 'enabled'",
            $table
        ));

        return [
            'recovery_codes' => $codes,
            'break_glass_configured' => $breakGlass > 0,
            'break_glass_enabled' => $breakGlassEnabled > 0,
            'ready' => $codes > 0 || $breakGlass > 0,
        ];
    }

    public function validatePolicySafety(array $policy): array
    {
        $errors = [];
        $methods = $policy['auth_methods'] ?? [];
        if ($methods === ['passkey'] && ! $this->readiness()['ready']) {
            $errors[] = __('Passkey-only policies require a recovery path.', 'ncdlabs-site-access-policies');
        }

        $authz = is_array($policy['authz'] ?? null) ? $policy['authz'] : [];
        $mode = (string) ($authz['mode'] ?? 'default_deny');
        $tree = is_array($authz['tree'] ?? null) ? $authz['tree'] : [];
        $isAllowAll = $mode === 'allow_all'
            || (($tree['op'] ?? '') === 'pred' && ($tree['type'] ?? '') === 'allow_all');

        if (empty($methods) && ! $isAllowAll && empty($policy['is_default'])) {
            $errors[] = __('Policy has no viable authentication method.', 'ncdlabs-site-access-policies');
        }

        return $errors;
    }
}
