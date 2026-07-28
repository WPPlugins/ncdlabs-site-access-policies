<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Authorization;

/**
 * Per-rule (or precedence-step) result. Never contains secrets.
 *
 * @param array<string, mixed> $diagnostics
 * @param list<string> $warnings
 */
final readonly class AuthorizationRuleResult
{
    /**
     * @param array<string, mixed> $diagnostics
     * @param list<string> $warnings
     */
    public function __construct(
        public AuthorizationRuleId $ruleId,
        public AuthorizationRuleStatus $status,
        public bool $matched,
        public bool $allowed,
        public bool $denied,
        public AuthorizationReasonCode $reasonCode,
        public array $diagnostics = [],
        public array $warnings = [],
    ) {
    }

    public static function allowed(AuthorizationRuleId $id, AuthorizationReasonCode $reason, array $diagnostics = []): self
    {
        return new self(
            $id,
            AuthorizationRuleStatus::Allowed,
            true,
            true,
            false,
            $reason,
            self::assertSafeDiagnostics($diagnostics),
        );
    }

    public static function denied(AuthorizationRuleId $id, AuthorizationReasonCode $reason, array $diagnostics = []): self
    {
        return new self(
            $id,
            AuthorizationRuleStatus::Denied,
            true,
            false,
            true,
            $reason,
            self::assertSafeDiagnostics($diagnostics),
        );
    }

    public static function noMatch(AuthorizationRuleId $id, AuthorizationReasonCode $reason, array $diagnostics = []): self
    {
        return new self(
            $id,
            AuthorizationRuleStatus::NoMatch,
            false,
            false,
            false,
            $reason,
            self::assertSafeDiagnostics($diagnostics),
        );
    }

    public static function skipped(AuthorizationRuleId $id, array $diagnostics = []): self
    {
        return new self(
            $id,
            AuthorizationRuleStatus::Skipped,
            false,
            false,
            false,
            AuthorizationReasonCode::NotApplicable,
            self::assertSafeDiagnostics($diagnostics),
        );
    }

    /**
     * @param array<string, mixed> $diagnostics
     * @return array<string, mixed>
     */
    public static function assertSafeDiagnostics(array $diagnostics): array
    {
        $forbidden = [
            'password', 'plaintext', 'hash', 'assertion', 'token',
            'cookie', 'recovery', 'private_key', 'session',
        ];
        foreach (array_keys($diagnostics) as $key) {
            $lower = strtolower((string) $key);
            foreach ($forbidden as $needle) {
                if (str_contains($lower, $needle)) {
                    unset($diagnostics[$key]);
                }
            }
        }

        return $diagnostics;
    }
}
