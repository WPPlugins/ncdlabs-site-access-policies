<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Authentication;

/**
 * Immutable per-method evaluation result. Never contains secrets.
 *
 * @param array<string, mixed> $diagnostics Safe only — no passwords, hashes, tokens, assertions.
 * @param list<string> $warnings
 */
final readonly class AuthenticationMethodResult
{
    /**
     * @param array<string, mixed> $diagnostics
     * @param list<string> $warnings
     */
    public function __construct(
        public AuthenticationMethodId $methodId,
        public AuthenticationMethodStatus $status,
        public bool $satisfied,
        public bool $challengeRequired,
        public AuthenticationReasonCode $reasonCode,
        public ?AuthenticatedIdentity $identity = null,
        public string $sessionSource = '',
        public array $diagnostics = [],
        public array $warnings = [],
    ) {
    }

    public static function satisfied(
        AuthenticationMethodId $id,
        AuthenticationReasonCode $reason,
        ?AuthenticatedIdentity $identity = null,
        string $sessionSource = '',
        array $diagnostics = [],
    ): self {
        return new self(
            $id,
            AuthenticationMethodStatus::Satisfied,
            true,
            false,
            $reason,
            $identity,
            $sessionSource,
            self::assertSafeDiagnostics($diagnostics),
        );
    }

    public static function challengeRequired(
        AuthenticationMethodId $id,
        AuthenticationReasonCode $reason,
        array $diagnostics = [],
    ): self {
        return new self(
            $id,
            AuthenticationMethodStatus::ChallengeRequired,
            false,
            true,
            $reason,
            null,
            '',
            self::assertSafeDiagnostics($diagnostics),
        );
    }

    public static function unsupported(AuthenticationMethodId $id, string $message = ''): self
    {
        return new self(
            $id,
            AuthenticationMethodStatus::Unsupported,
            false,
            false,
            AuthenticationReasonCode::AuthenticationMethodUnsupported,
            null,
            '',
            ['message' => $message],
            $message !== '' ? [$message] : [],
        );
    }

    /**
     * @param array<string, mixed> $diagnostics
     * @return array<string, mixed>
     */
    public static function assertSafeDiagnostics(array $diagnostics): array
    {
        $forbidden = [
            'password', 'plaintext', 'hash', 'assertion', 'challenge_bytes',
            'token', 'cookie', 'recovery', 'private_key', 'credential_id_raw',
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
