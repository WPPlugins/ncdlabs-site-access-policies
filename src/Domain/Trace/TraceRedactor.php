<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Trace;

/**
 * Redacts secrets from diagnostic bags before they enter a TraceEvent.
 */
final class TraceRedactor
{
    /** @var list<string> */
    private const FORBIDDEN_NEEDLES = [
        'password',
        'plaintext',
        'hash',
        'assertion',
        'token',
        'cookie',
        'recovery',
        'secret',
        'nonce',
        'private_key',
        'authorization',
        'csrf',
    ];

    /** @var list<string> */
    private const ALLOWED_PASSWORDISH = [
        'password_ok',
        'password_session',
        'password_id',
        'password_required',
        'uses_password',
    ];

    /**
     * @param array<string, mixed> $diagnostics
     * @return array<string, mixed>
     */
    public static function redact(array $diagnostics): array
    {
        foreach (array_keys($diagnostics) as $key) {
            $lower = strtolower((string) $key);
            if (self::isAllowedPasswordish($lower)) {
                continue;
            }
            foreach (self::FORBIDDEN_NEEDLES as $needle) {
                if (str_contains($lower, $needle)) {
                    unset($diagnostics[$key]);
                    break;
                }
            }
        }

        foreach ($diagnostics as $key => $value) {
            if (is_array($value)) {
                /** @var array<string, mixed> $value */
                $diagnostics[$key] = self::redact($value);
            } elseif (is_string($value) && self::looksLikeSecret($value)) {
                $diagnostics[$key] = '[redacted]';
            }
        }

        return $diagnostics;
    }

    private static function isAllowedPasswordish(string $lower): bool
    {
        foreach (self::ALLOWED_PASSWORDISH as $ok) {
            if ($lower === $ok || str_ends_with($lower, '_' . $ok)) {
                return true;
            }
        }

        return false;
    }

    private static function looksLikeSecret(string $value): bool
    {
        if (str_starts_with(strtolower($value), 'bearer ')) {
            return true;
        }

        return strlen($value) >= 48 && preg_match('/^[A-Za-z0-9+\/_.=-]+$/', $value) === 1;
    }
}
