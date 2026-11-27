<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Auth;

use WPAccessPolicyManager\Support\RequestVars;

/**
 * Tracks satisfied auth methods when a policy requires auth_mode=all.
 *
 * Partial-auth state is policy-scoped (token cookie + per-policy transient),
 * expires after TTL, and is cleared after successful completion. Possession of
 * the httponly cookie is the bearer for the partial-auth binder (same class as
 * session cookies). Fixation resistance: a missing/invalid cookie mints a new
 * token rather than attaching to a client-supplied value.
 */
final class AuthModeTracker
{
    private const COOKIE = 'wpapm_partial_auth';
    private const TTL = 900;

    /**
     * @param list<string> $requiredMethods
     * @return array{complete:bool,satisfied:list<string>,token:string}
     */
    public function record(int $policyId, string $method, array $requiredMethods): array
    {
        $requiredMethods = $this->normalizeRequired($requiredMethods);
        $method = $this->normalizeMethod($method, $requiredMethods);
        if ($requiredMethods === []) {
            return ['complete' => true, 'satisfied' => [$method], 'token' => ''];
        }

        $token = $this->token(true);
        $key = $this->transientKey($token, $policyId);
        $satisfied = get_transient($key);
        if (! is_array($satisfied)) {
            $satisfied = [];
        }
        $satisfied[] = $method;
        $satisfied = array_values(array_unique(array_map('strval', $satisfied)));
        set_transient($key, $satisfied, self::TTL);
        $this->setCookie($token);

        $complete = $this->isComplete($satisfied, $requiredMethods);

        return [
            'complete' => $complete,
            'satisfied' => $satisfied,
            'token' => $token,
        ];
    }

    /**
     * @param list<string> $requiredMethods
     * @return list<string>
     */
    public function satisfied(int $policyId, array $requiredMethods = []): array
    {
        unset($requiredMethods);
        $token = $this->token(false);
        if ($token === '') {
            return [];
        }
        $data = get_transient($this->transientKey($token, $policyId));

        return is_array($data) ? array_values(array_unique(array_map('strval', $data))) : [];
    }

    public function clear(int $policyId): void
    {
        $token = $this->token(false);
        if ($token !== '') {
            delete_transient($this->transientKey($token, $policyId));
        }
        $this->clearCookie();
    }

    /**
     * @param list<string> $satisfied
     * @param list<string> $required
     */
    public function isComplete(array $satisfied, array $required): bool
    {
        $required = $this->normalizeRequired($required);
        if ($required === []) {
            return false;
        }
        foreach ($required as $method) {
            if (! in_array($method, $satisfied, true)) {
                return false;
            }
        }

        return true;
    }

    public function ttlSeconds(): int
    {
        return self::TTL;
    }

    /**
     * @param list<string> $required
     * @return list<string>
     */
    private function normalizeRequired(array $required): array
    {
        $out = [];
        foreach ($required as $method) {
            $normalized = $this->normalizeMethod((string) $method, []);
            if ($normalized !== '') {
                $out[] = $normalized;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * @param list<string> $required
     */
    private function normalizeMethod(string $method, array $required): string
    {
        $method = sanitize_key($method);
        if ($method === 'email') {
            $method = 'verified_email';
        }
        if (in_array($method, ['oidc', 'saml', 'sso'], true)) {
            if ($required === [] || in_array('idp', $required, true) || in_array($method, $required, true)) {
                return in_array($method, $required, true) ? $method : 'idp';
            }
        }

        return $method;
    }

    private function token(bool $mintIfMissing): string
    {
        $existing = RequestVars::cookie(self::COOKIE);
        if ($existing !== '' && preg_match('/^[a-f0-9]{32}$/', $existing)) {
            return $existing;
        }

        if (! $mintIfMissing) {
            return '';
        }

        // Fixation resistance: never accept malformed client values as binders.
        return bin2hex(random_bytes(16));
    }

    private function transientKey(string $token, int $policyId): string
    {
        return 'wpapm_auth_all_' . hash('sha256', $token . '|' . $policyId);
    }

    private function setCookie(string $token): void
    {
        if (headers_sent()) {
            throw new \RuntimeException(__('Could not establish the authentication session because response headers were already sent.', 'ncdlabs-site-access-policies'));
        }
        $secure = is_ssl() || str_starts_with((string) home_url(), 'https://');
        setcookie(self::COOKIE, $token, [
            'expires' => time() + self::TTL,
            'path' => defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/',
            'domain' => defined('COOKIE_DOMAIN') ? (string) COOKIE_DOMAIN : '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE[self::COOKIE] = $token;
    }

    private function clearCookie(): void
    {
        $secure = is_ssl() || str_starts_with((string) home_url(), 'https://');
        setcookie(self::COOKIE, '', [
            'expires' => time() - 3600,
            'path' => defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/',
            'domain' => defined('COOKIE_DOMAIN') ? (string) COOKIE_DOMAIN : '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        unset($_COOKIE[self::COOKIE]);
    }
}
