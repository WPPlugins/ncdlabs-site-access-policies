<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Privacy export/erase uses custom tables via TableNames.

namespace WPAccessPolicyManager\Support;

/**
 * WordPress personal-data exporter and eraser for plugin-owned records.
 *
 * Retention: audit rows are anonymized (not deleted) so access-security
 * forensics remain available under an explicit retention rule.
 */
final class Privacy
{
    private const PAGE_SIZE = 50;

    public static function registerExporter(array $exporters): array
    {
        $exporters['wpapm'] = [
            'exporter_friendly_name' => __('ncdLabs Site Access Policies', 'ncdlabs-site-access-policies'),
            'callback' => [self::class, 'export'],
        ];

        return $exporters;
    }

    public static function registerEraser(array $erasers): array
    {
        $erasers['wpapm'] = [
            'eraser_friendly_name' => __('ncdLabs Site Access Policies', 'ncdlabs-site-access-policies'),
            'callback' => [self::class, 'erase'],
        ];

        return $erasers;
    }

    /**
     * @return array{data: list<array<string, mixed>>, done: bool}
     */
    public static function export(string $email, int $page = 1): array
    {
        $page = max(1, $page);
        $user = get_user_by('email', $email);
        $userId = $user ? (int) $user->ID : 0;

        $groups = [
            1 => static fn (): array => self::exportSessions($userId, $email),
            2 => static fn (): array => self::exportPasskeys($userId),
            3 => static fn (): array => self::exportAuthorizedUsers($userId),
            4 => static fn (): array => self::exportAccessGroupMembers($userId, $email),
            5 => static fn (): array => self::exportAudit($userId, $email),
        ];

        if (! isset($groups[$page])) {
            return ['data' => [], 'done' => true];
        }

        $items = ($groups[$page])();

        return [
            'data' => $items,
            'done' => $page >= count($groups),
        ];
    }

    /**
     * @return array{
     *   items_removed: bool,
     *   items_retained: bool,
     *   messages: list<string>,
     *   done: bool
     * }
     */
    public static function erase(string $email, int $page = 1): array
    {
        $page = max(1, $page);
        $user = get_user_by('email', $email);
        $userId = $user ? (int) $user->ID : 0;
        $removed = false;
        $retained = false;
        $messages = [];

        $steps = [
            1 => static function () use ($userId, &$removed): void {
                $removed = self::eraseSessions($userId) || $removed;
            },
            2 => static function () use ($userId, &$removed): void {
                $removed = self::erasePasskeys($userId) || $removed;
            },
            3 => static function () use ($userId, &$removed): void {
                $removed = self::eraseAuthorizedUsers($userId) || $removed;
            },
            4 => static function () use ($userId, $email, &$removed): void {
                $removed = self::eraseAccessGroupMembers($userId, $email) || $removed;
            },
            5 => static function () use ($userId, $email, &$retained, &$messages): void {
                $count = self::anonymizeAudit($userId, $email);
                if ($count > 0) {
                    $retained = true;
                    $messages[] = sprintf(
                        /* translators: %d: number of anonymized audit rows */
                        __('Retained %d anonymized audit event(s) for security retention (user identifiers, IP addresses, and user agents redacted). Shared policies and vault credentials belonging to other users were not modified.', 'ncdlabs-site-access-policies'),
                        $count
                    );
                }
            },
        ];

        if (! isset($steps[$page])) {
            return [
                'items_removed' => false,
                'items_retained' => false,
                'messages' => [],
                'done' => true,
            ];
        }

        ($steps[$page])();

        return [
            'items_removed' => $removed,
            'items_retained' => $retained,
            'messages' => $messages,
            'done' => $page >= count($steps),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function exportSessions(int $userId, string $email): array
    {
        if ($userId <= 0) {
            return [];
        }
        global $wpdb;
        $table = TableNames::sessions();
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT id, policy_id, session_type, auth_method, wp_user_id, ip_address, user_agent, created_at, expires_at FROM %i WHERE wp_user_id = %d LIMIT %d',
                $table,
                $userId,
                self::PAGE_SIZE
            ),
            ARRAY_A
        ) ?: [];

        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'group_id' => 'wpapm-sessions',
                'group_label' => __('Access sessions', 'ncdlabs-site-access-policies'),
                'item_id' => 'session-' . $row['id'],
                'data' => [
                    ['name' => 'email', 'value' => $email],
                    ['name' => 'user_id', 'value' => (string) $row['wp_user_id']],
                    ['name' => 'policy_id', 'value' => (string) $row['policy_id']],
                    ['name' => 'session_type', 'value' => (string) $row['session_type']],
                    ['name' => 'auth_method', 'value' => (string) $row['auth_method']],
                    ['name' => 'ip_address', 'value' => (string) $row['ip_address']],
                    ['name' => 'user_agent', 'value' => (string) $row['user_agent']],
                    ['name' => 'created_at', 'value' => (string) $row['created_at']],
                    ['name' => 'expires_at', 'value' => (string) ($row['expires_at'] ?? '')],
                ],
            ];
        }

        return $items;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function exportPasskeys(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        global $wpdb;
        $table = TableNames::passkeys();
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT id, wp_user_id, label, status, created_at FROM %i WHERE wp_user_id = %d LIMIT %d',
                $table,
                $userId,
                self::PAGE_SIZE
            ),
            ARRAY_A
        ) ?: [];

        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'group_id' => 'wpapm-passkeys',
                'group_label' => __('Passkeys', 'ncdlabs-site-access-policies'),
                'item_id' => 'passkey-' . $row['id'],
                'data' => [
                    ['name' => 'user_id', 'value' => (string) $row['wp_user_id']],
                    ['name' => 'label', 'value' => (string) ($row['label'] ?? '')],
                    ['name' => 'status', 'value' => (string) ($row['status'] ?? '')],
                    ['name' => 'created_at', 'value' => (string) ($row['created_at'] ?? '')],
                ],
            ];
        }

        return $items;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function exportAuthorizedUsers(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        global $wpdb;
        $table = TableNames::authorizedUsers();
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT id, policy_id, wp_user_id, created_at FROM %i WHERE wp_user_id = %d LIMIT %d',
                $table,
                $userId,
                self::PAGE_SIZE
            ),
            ARRAY_A
        ) ?: [];

        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'group_id' => 'wpapm-authorized-users',
                'group_label' => __('Authorized user links', 'ncdlabs-site-access-policies'),
                'item_id' => 'authorized-' . $row['id'],
                'data' => [
                    ['name' => 'user_id', 'value' => (string) $row['wp_user_id']],
                    ['name' => 'policy_id', 'value' => (string) $row['policy_id']],
                    ['name' => 'created_at', 'value' => (string) ($row['created_at'] ?? '')],
                ],
            ];
        }

        return $items;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function exportAccessGroupMembers(int $userId, string $email): array
    {
        global $wpdb;
        $table = TableNames::accessGroupMembers();
        $items = [];

        if ($userId > 0) {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT id, group_id, member_type, member_value FROM %i WHERE member_type = %s AND member_value = %s LIMIT %d',
                    $table,
                    'user',
                    (string) $userId,
                    self::PAGE_SIZE
                ),
                ARRAY_A
            ) ?: [];
            foreach ($rows as $row) {
                $items[] = self::memberItem($row);
            }
        }

        if ($email !== '') {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT id, group_id, member_type, member_value FROM %i WHERE member_type = %s AND member_value = %s LIMIT %d',
                    $table,
                    'email',
                    strtolower($email),
                    self::PAGE_SIZE
                ),
                ARRAY_A
            ) ?: [];
            foreach ($rows as $row) {
                $items[] = self::memberItem($row);
            }
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function memberItem(array $row): array
    {
        return [
            'group_id' => 'wpapm-access-group-members',
            'group_label' => __('Access group memberships', 'ncdlabs-site-access-policies'),
            'item_id' => 'agm-' . $row['id'],
            'data' => [
                ['name' => 'group_id', 'value' => (string) $row['group_id']],
                ['name' => 'member_type', 'value' => (string) $row['member_type']],
                ['name' => 'member_value', 'value' => (string) $row['member_value']],
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function exportAudit(int $userId, string $email): array
    {
        global $wpdb;
        $table = TableNames::audit();
        $items = [];

        if ($userId > 0) {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT id, event_type, policy_id, user_id, ip_address, user_agent, result, reason, created_at FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT %d',
                    $table,
                    $userId,
                    self::PAGE_SIZE
                ),
                ARRAY_A
            ) ?: [];
            foreach ($rows as $row) {
                $items[] = [
                    'group_id' => 'wpapm-audit',
                    'group_label' => __('Audit events', 'ncdlabs-site-access-policies'),
                    'item_id' => 'audit-' . $row['id'],
                    'data' => [
                        ['name' => 'email', 'value' => $email],
                        ['name' => 'user_id', 'value' => (string) $row['user_id']],
                        ['name' => 'event_type', 'value' => (string) $row['event_type']],
                        ['name' => 'policy_id', 'value' => (string) ($row['policy_id'] ?? '')],
                        ['name' => 'ip_address', 'value' => (string) ($row['ip_address'] ?? '')],
                        ['name' => 'user_agent', 'value' => (string) ($row['user_agent'] ?? '')],
                        ['name' => 'result', 'value' => (string) ($row['result'] ?? '')],
                        ['name' => 'reason', 'value' => (string) ($row['reason'] ?? '')],
                        ['name' => 'created_at', 'value' => (string) ($row['created_at'] ?? '')],
                    ],
                ];
            }
        }

        return $items;
    }

    private static function eraseSessions(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        global $wpdb;
        $deleted = $wpdb->delete(TableNames::sessions(), ['wp_user_id' => $userId], ['%d']);

        return (int) $deleted > 0;
    }

    private static function erasePasskeys(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        global $wpdb;
        $deleted = $wpdb->delete(TableNames::passkeys(), ['wp_user_id' => $userId], ['%d']);

        return (int) $deleted > 0;
    }

    private static function eraseAuthorizedUsers(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        global $wpdb;
        $deleted = $wpdb->delete(TableNames::authorizedUsers(), ['wp_user_id' => $userId], ['%d']);

        return (int) $deleted > 0;
    }

    private static function eraseAccessGroupMembers(int $userId, string $email): bool
    {
        global $wpdb;
        $table = TableNames::accessGroupMembers();
        $count = 0;
        if ($userId > 0) {
            $count += (int) $wpdb->delete($table, [
                'member_type' => 'user',
                'member_value' => (string) $userId,
            ], ['%s', '%s']);
        }
        if ($email !== '') {
            $count += (int) $wpdb->delete($table, [
                'member_type' => 'email',
                'member_value' => strtolower($email),
            ], ['%s', '%s']);
        }

        return $count > 0;
    }

    private static function anonymizeAudit(int $userId, string $email): int
    {
        if ($userId <= 0) {
            return 0;
        }
        global $wpdb;
        $table = TableNames::audit();
        $updated = $wpdb->query(
            $wpdb->prepare(
                'UPDATE %i SET user_id = NULL, actor = %s, subject = NULL, ip_address = %s, user_agent = %s WHERE user_id = %d',
                $table,
                'anonymized',
                '0.0.0.0',
                'redacted',
                $userId
            )
        );

        return max(0, (int) $updated);
    }
}
