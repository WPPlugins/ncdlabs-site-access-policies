<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Custom wp_wpapm_* tables; identifiers from TableNames only.

namespace WPAccessPolicyManager\Audit;

use WPAccessPolicyManager\Support\RequestVars;
use WPAccessPolicyManager\Support\TableNames;

final class AuditService
{
    public function log(string $eventType, array $data = []): void
    {
        global $wpdb;
        $row = [
            'event_type' => $eventType,
            'severity' => (string) ($data['severity'] ?? 'info'),
            'actor' => isset($data['actor']) ? (string) $data['actor'] : (string) get_current_user_id(),
            'subject' => isset($data['subject']) ? (string) $data['subject'] : null,
            'policy_id' => isset($data['policy_id']) ? (int) $data['policy_id'] : null,
            'user_id' => isset($data['user_id']) ? (int) $data['user_id'] : (get_current_user_id() ?: null),
            'credential_id' => isset($data['credential_id']) ? (string) $data['credential_id'] : null,
            'ip_address' => self::clientIp(),
            'user_agent' => substr(RequestVars::server('HTTP_USER_AGENT'), 0, 500),
            'result' => isset($data['result']) ? (string) $data['result'] : null,
            'reason' => isset($data['reason']) ? (string) $data['reason'] : null,
            'metadata' => isset($data['metadata']) ? wp_json_encode($data['metadata']) : null,
            'created_at' => current_time('mysql', true),
        ];
        if ($wpdb->insert(TableNames::audit(), $row) === false && defined('WP_DEBUG') && WP_DEBUG) {
            error_log('[WPAPM] Audit event could not be stored.');
        }

        try {
            \WPAccessPolicyManager\wpapm_container()
                ->get(\WPAccessPolicyManager\Enterprise\SiemService::class)
                ->forward([
                    'event_type' => $eventType,
                    'severity' => $row['severity'],
                    'result' => $row['result'],
                    'reason' => $row['reason'],
                    'policy_id' => $row['policy_id'],
                    'user_id' => $row['user_id'],
                    'site' => home_url(),
                    'created_at' => $row['created_at'],
                ]);
        } catch (\Throwable) {
            // SIEM forwarding must never break audit writes.
        }
    }

    public function search(array $args = []): array
    {
        global $wpdb;
        $table = TableNames::audit();
        $limit = min(500, max(1, (int) ($args['limit'] ?? 100)));
        $eventType = ! empty($args['event_type']) ? (string) $args['event_type'] : null;
        $from = ! empty($args['from']) ? (string) $args['from'] : null;
        $to = ! empty($args['to']) ? (string) $args['to'] : null;

        $filterKey = ($eventType !== null ? 'e' : '')
            . ($from !== null ? 'f' : '')
            . ($to !== null ? 't' : '');

        $rows = match ($filterKey) {
            'eft' => $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT * FROM %i WHERE 1=1 AND event_type = %s AND created_at >= %s AND created_at <= %s ORDER BY id DESC LIMIT %d',
                    $table,
                    $eventType,
                    $from,
                    $to,
                    $limit
                ),
                ARRAY_A
            ),
            'ef' => $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT * FROM %i WHERE 1=1 AND event_type = %s AND created_at >= %s ORDER BY id DESC LIMIT %d',
                    $table,
                    $eventType,
                    $from,
                    $limit
                ),
                ARRAY_A
            ),
            'et' => $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT * FROM %i WHERE 1=1 AND event_type = %s AND created_at <= %s ORDER BY id DESC LIMIT %d',
                    $table,
                    $eventType,
                    $to,
                    $limit
                ),
                ARRAY_A
            ),
            'ft' => $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT * FROM %i WHERE 1=1 AND created_at >= %s AND created_at <= %s ORDER BY id DESC LIMIT %d',
                    $table,
                    $from,
                    $to,
                    $limit
                ),
                ARRAY_A
            ),
            'e' => $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT * FROM %i WHERE 1=1 AND event_type = %s ORDER BY id DESC LIMIT %d',
                    $table,
                    $eventType,
                    $limit
                ),
                ARRAY_A
            ),
            'f' => $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT * FROM %i WHERE 1=1 AND created_at >= %s ORDER BY id DESC LIMIT %d',
                    $table,
                    $from,
                    $limit
                ),
                ARRAY_A
            ),
            't' => $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT * FROM %i WHERE 1=1 AND created_at <= %s ORDER BY id DESC LIMIT %d',
                    $table,
                    $to,
                    $limit
                ),
                ARRAY_A
            ),
            default => $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT * FROM %i WHERE 1=1 ORDER BY id DESC LIMIT %d',
                    $table,
                    $limit
                ),
                ARRAY_A
            ),
        };

        $userIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['user_id'] ?? 0),
            $rows ?: []
        ))));
        $usersById = [];
        if ($userIds !== []) {
            foreach (get_users([
                'include' => $userIds,
                'number' => count($userIds),
                'fields' => ['ID', 'user_login'],
            ]) as $user) {
                $usersById[(int) $user->ID] = (string) $user->user_login;
            }
        }

        return array_map(static function (array $row) use ($usersById): array {
            $row['id'] = (int) $row['id'];
            $row['metadata'] = json_decode((string) ($row['metadata'] ?? '{}'), true) ?: [];
            $userId = isset($row['user_id']) ? (int) $row['user_id'] : 0;
            $row['user_id'] = $userId > 0 ? $userId : null;
            $row['user_login'] = null;
            if ($userId > 0 && isset($usersById[$userId])) {
                $row['user_login'] = $usersById[$userId];
            }

            return $row;
        }, $rows ?: []);
    }

    public function export(string $format = 'json'): string
    {
        $rows = $this->search(['limit' => 5000]);
        if ($format === 'csv') {
            $lines = [
                self::csvLine(['id', 'event_type', 'severity', 'result', 'reason', 'created_at']),
            ];
            foreach ($rows as $row) {
                $lines[] = self::csvLine([
                    (string) $row['id'],
                    (string) $row['event_type'],
                    (string) $row['severity'],
                    (string) $row['result'],
                    (string) $row['reason'],
                    (string) $row['created_at'],
                ]);
            }

            return implode("\n", $lines) . "\n";
        }

        return (string) wp_json_encode($rows);
    }

    public function cleanupExpired(): void
    {
        $days = (int) get_option('wpapm_audit_retention_days', 30);
        global $wpdb;
        $wpdb->query($wpdb->prepare(
            'DELETE FROM %i WHERE created_at < %s',
            TableNames::audit(),
            gmdate('Y-m-d H:i:s', time() - ($days * DAY_IN_SECONDS))
        ));
    }

    /**
     * @param list<string> $fields
     */
    private static function csvLine(array $fields): string
    {
        $escaped = [];
        foreach ($fields as $field) {
            // Spreadsheet applications may evaluate cells beginning with formula
            // markers even when the CSV field is quoted. Prefix an apostrophe
            // when whitespace/control characters precede a formula marker too.
            if (preg_match('/^[\x00-\x20]*[=+\-@]/', $field) === 1) {
                $field = "'" . $field;
            }
            $field = str_replace('"', '""', $field);
            $escaped[] = '"' . $field . '"';
        }

        return implode(',', $escaped);
    }

    private static function clientIp(): string
    {
        $ip = RequestVars::server('REMOTE_ADDR');
        if (! (bool) get_option('wpapm_anonymize_ip', false)) {
            return substr($ip, 0, 45);
        }

        $packed = inet_pton($ip);
        if ($packed === false) {
            return '';
        }
        if (strlen($packed) === 4) {
            $packed[3] = "\0";
        } else {
            $packed = substr($packed, 0, 8) . str_repeat("\0", 8);
        }

        return inet_ntop($packed) ?: '';
    }
}
