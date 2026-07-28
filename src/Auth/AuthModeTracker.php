<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Auth;

use WPAccessPolicyManager\Support\RequestVars;

/**
 * Tracks satisfied auth methods when a policy requires auth_mode=all.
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
        $requiredMethods = array_values(array_unique(array_filter($requiredMethods)));
        if ($requiredMethods === []) {
            return ['complete' => true, 'satisfied' => [$method], 'token' => ''];
        }

        $token = $this->token();
        $key = $this->transientKey($token, $policyId);
        $satisfied = get_transient($key);
        if (! is_array($satisfied)) {
            $satisfied = [];
        }
        $satisfied[] = $method;
        $satisfied = array_values(array_unique($satisfied));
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
        $token = $this->token();
        $data = get_transient($this->transientKey($token, $policyId));

        return is_array($data) ? array_values(array_unique($data)) : [];
    }

    public function clear(int $policyId): void
    {
        $token = $this->token();
        delete_transient($this->transientKey($token, $policyId));
    }

    /**
     * @param list<string> $satisfied
     * @param list<string> $required
     */
    public function isComplete(array $satisfied, array $required): bool
    {
        foreach ($required as $method) {
            if (! in_array($method, $satisfied, true)) {
                return false;
            }
        }

        return $required !== [];
    }

    private function token(): string
    {
        $existing = RequestVars::cookie(self::COOKIE);
        if ($existing !== '' && preg_match('/^[a-f0-9]{32,64}$/', $existing)) {
            return $existing;
        }

        return bin2hex(random_bytes(16));
    }

    private function transientKey(string $token, int $policyId): string
    {
        return 'wpapm_auth_all_' . md5($token . '|' . $policyId);
    }

    private function setCookie(string $token): void
    {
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
}
