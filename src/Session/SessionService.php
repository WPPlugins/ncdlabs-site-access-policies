<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Custom wp_wpapm_* tables; identifiers from TableNames only.

namespace WPAccessPolicyManager\Session;

use WPAccessPolicyManager\Support\RequestVars;

use WPAccessPolicyManager\Support\TableNames;

final class SessionService
{
    public const COOKIE = 'wpapm_session';

    private bool $hooksRegistered = false;

    public function registerHooks(): void
    {
        if ($this->hooksRegistered) {
            return;
        }

        add_action('wpapm_password_rotated', [$this, 'onPasswordRotated'], 10, 1);
        add_action('wpapm_passkey_revoked', [$this, 'onPasskeyRevoked'], 10, 1);
        $this->hooksRegistered = true;
    }

    /** @param int|string $credentialId */
    public function onPasswordRotated($credentialId): void
    {
        $this->revokeByCredential((string) $credentialId, 'password');
    }

    /** @param int|string $credentialId */
    public function onPasskeyRevoked($credentialId): void
    {
        $this->revokeByCredential((string) $credentialId, 'passkey');
    }

    public function create(array $data): string
    {
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        $ttl = (int) ($data['ttl'] ?? $data['duration'] ?? 86400);
        if ($ttl < 60) {
            $ttl = 60;
        }
        $idle = (int) ($data['idle_timeout'] ?? 3600);
        if ($idle < 60) {
            $idle = 60;
        }
        $now = time();
        $expires = $now + $ttl;

        $userId = isset($data['wp_user_id']) ? (int) $data['wp_user_id'] : null;
        if ($userId) {
            $this->enforceConcurrency($userId, (int) ($data['max_sessions'] ?? 0));
        }

        global $wpdb;
        $inserted = $wpdb->insert(TableNames::sessions(), [
            'token_hash' => $hash,
            'policy_id' => isset($data['policy_id']) ? (int) $data['policy_id'] : null,
            'session_type' => (string) ($data['session_type'] ?? 'credential'),
            'auth_method' => (string) ($data['auth_method'] ?? 'password'),
            'wp_user_id' => $userId,
            'credential_id' => isset($data['credential_id']) ? (string) $data['credential_id'] : null,
            'ip_address' => $this->clientIp(),
            'user_agent' => substr(RequestVars::server('HTTP_USER_AGENT'), 0, 500),
            'created_at' => gmdate('Y-m-d H:i:s', $now),
            'last_activity_at' => gmdate('Y-m-d H:i:s', $now),
            'expires_at' => gmdate('Y-m-d H:i:s', $expires),
            'idle_timeout' => $idle,
        ]);
        if ($inserted === false) {
            throw new \RuntimeException(__('Could not create an authentication session.', 'ncdlabs-site-access-policies'));
        }

        $this->setCookie($token, $expires);

        return $token;
    }

    private function enforceConcurrency(int $userId, int $policyMax): void
    {
        $max = $policyMax > 0 ? $policyMax : (int) get_option('wpapm_max_sessions_per_user', 0);
        if ($max <= 0) {
            return;
        }

        global $wpdb;
        $table = TableNames::sessions();
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT id FROM %i WHERE wp_user_id = %d AND revoked_at IS NULL AND expires_at > UTC_TIMESTAMP() ORDER BY created_at ASC',
            $table,
            $userId
        ), ARRAY_A);

        $count = count($rows ?: []);
        $overflow = $count - $max + 1; // room for the new session
        if ($overflow <= 0) {
            return;
        }

        foreach (array_slice($rows ?: [], 0, $overflow) as $row) {
            $this->revoke((int) $row['id']);
        }
    }

    public function validate(string $token, ?int $policyId = null): bool
    {
        if ($token === '') {
            return false;
        }

        $hash = hash('sha256', $token);
        global $wpdb;
        $table = TableNames::sessions();
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE token_hash = %s AND revoked_at IS NULL',
            $table,
            $hash
        ), ARRAY_A);

        if (! $row) {
            return false;
        }

        $now = time();
        if (strtotime((string) $row['expires_at'] . ' UTC') < $now) {
            return false;
        }

        $idle = (int) ($row['idle_timeout'] ?? 3600);
        $lastActivity = strtotime((string) $row['last_activity_at'] . ' UTC');
        if ($lastActivity && ($now - $lastActivity) > $idle) {
            return false;
        }

        // Fail closed: session must be bound to the matched policy,
        // except short-lived recovery sessions.
        if ($policyId !== null) {
            $sessionType = (string) ($row['session_type'] ?? '');
            if ($sessionType !== 'recovery') {
                $sessionPolicy = $row['policy_id'] !== null ? (int) $row['policy_id'] : null;
                if ($sessionPolicy === null || $sessionPolicy !== $policyId) {
                    return false;
                }
            }
        }

        $wpdb->update(
            $table,
            ['last_activity_at' => gmdate('Y-m-d H:i:s')],
            ['id' => (int) $row['id']],
            ['%s'],
            ['%d']
        );

        return true;
    }

    public function listActive(): array
    {
        global $wpdb;
        $table = TableNames::sessions();
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE revoked_at IS NULL AND expires_at > UTC_TIMESTAMP() ORDER BY last_activity_at DESC LIMIT 200',
                $table
            ),
            ARRAY_A
        );

        return array_map(static function (array $row): array {
            $row['id'] = (int) $row['id'];
            unset($row['token_hash']);

            return $row;
        }, $rows ?: []);
    }

    public function revoke(int $id): void
    {
        global $wpdb;
        if ($wpdb->update(
            TableNames::sessions(),
            ['revoked_at' => gmdate('Y-m-d H:i:s')],
            ['id' => $id],
            ['%s'],
            ['%d']
        ) === false) {
            throw new \RuntimeException(__('Could not revoke the session.', 'ncdlabs-site-access-policies'));
        }
    }

    public function revokeAll(): void
    {
        global $wpdb;
        if ($wpdb->query($wpdb->prepare('UPDATE %i SET revoked_at = UTC_TIMESTAMP() WHERE revoked_at IS NULL', TableNames::sessions())) === false) {
            throw new \RuntimeException(__('Could not revoke sessions.', 'ncdlabs-site-access-policies'));
        }
        $this->clearCookie();
    }

    /**
     * Revoke sessions that used a specific credential (password or passkey id).
     */
    public function revokeByCredential(string $credentialId, string $authMethod): void
    {
        if ($credentialId === '') {
            return;
        }

        global $wpdb;
        $table = TableNames::sessions();
        if ($wpdb->query($wpdb->prepare(
            'UPDATE %i SET revoked_at = UTC_TIMESTAMP()
             WHERE revoked_at IS NULL AND credential_id = %s AND auth_method = %s',
            $table,
            $credentialId,
            $authMethod
        )) === false) {
            throw new \RuntimeException(__('Could not revoke sessions for the credential.', 'ncdlabs-site-access-policies'));
        }

        // Also drop the current browser cookie if it belongs to a matching (now revoked) session.
        $token = RequestVars::cookie(self::COOKIE);
        if ($token !== '' && ! $this->validate($token)) {
            $this->clearCookie();
        }
    }

    private function cookieArgs(int $expires): array
    {
        $secure = is_ssl() || str_starts_with((string) home_url(), 'https://');

        return [
            'expires' => $expires,
            'path' => COOKIEPATH ?: '/',
            'domain' => COOKIE_DOMAIN ?: '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }

    private function setCookie(string $token, int $expires): void
    {
        if (headers_sent()) {
            throw new \RuntimeException(__('Could not establish the session because response headers were already sent.', 'ncdlabs-site-access-policies'));
        }
        setcookie(self::COOKIE, $token, $this->cookieArgs($expires));
        $_COOKIE[self::COOKIE] = $token;
    }

    private function clearCookie(): void
    {
        setcookie(self::COOKIE, '', $this->cookieArgs(time() - 3600));
        unset($_COOKIE[self::COOKIE]);
    }

    private function clientIp(): string
    {
        $ip = RequestVars::server('REMOTE_ADDR');
        $anonymize = (bool) get_option('wpapm_anonymize_ip', false);
        if ($anonymize) {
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

        return substr((string) $ip, 0, 45);
    }
}
