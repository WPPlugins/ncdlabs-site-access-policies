<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Support;

/**
 * WordPress transient-backed attempt counter for public auth / recovery rate limits.
 */
final class TransientRateLimiter
{
    public const WINDOW_15_MIN = 900; // 15 minutes

    /**
     * @return array{limited: bool, attempts: int}
     */
    public function snapshot(string $key, int $maxAttempts): array
    {
        $attempts = (int) get_transient($key);

        return [
            'attempts' => $attempts,
            'limited' => $attempts >= $maxAttempts,
        ];
    }

    public function isLimited(string $key, int $maxAttempts): bool
    {
        return (int) get_transient($key) >= $maxAttempts;
    }

    public function attempts(string $key): int
    {
        return (int) get_transient($key);
    }

    public function hit(string $key, int $windowSeconds = self::WINDOW_15_MIN): int
    {
        $attempts = (int) get_transient($key) + 1;
        set_transient($key, $attempts, $windowSeconds);

        return $attempts;
    }

    public function clear(string $key): void
    {
        delete_transient($key);
    }

    public static function authKey(string $ip, string $suffix): string
    {
        return 'wpapm_auth_rl_' . md5($ip . '|' . $suffix);
    }

    public static function recoveryKey(string $ip): string
    {
        return 'wpapm_recovery_rl_' . md5($ip);
    }
}
