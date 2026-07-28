<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Decision;

use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethodId;
use WPAccessPolicyManager\Domain\Challenge\ChallengePresentationType;
use WPAccessPolicyManager\Domain\Challenge\ChallengeReasonCode;
use WPAccessPolicyManager\Domain\Challenge\ChallengeStrategyId;

/**
 * Structured challenge selection result. Never contains HTML or secrets.
 *
 * @param list<AuthenticationMethodId> $candidateMethods
 * @param list<string> $rejectedStrategies Strategy ID values
 * @param array<string, mixed> $diagnostics
 */
final readonly class ChallengeDecision
{
    /**
     * @param list<AuthenticationMethodId> $candidateMethods
     * @param list<string> $rejectedStrategies
     * @param array<string, mixed> $diagnostics
     */
    public function __construct(
        public ChallengeType $type,
        public bool $shouldRender,
        public DecisionReasonCode $reasonCode,
        public ChallengePresentationType $presentationType = ChallengePresentationType::HtmlChallenge,
        public ChallengeStrategyId $strategyId = ChallengeStrategyId::None,
        public ChallengeReasonCode $challengeReasonCode = ChallengeReasonCode::ChallengeNotRequired,
        public array $candidateMethods = [],
        public bool $retryPermitted = true,
        public bool $recoveryAvailable = true,
        public int $httpStatus = 401,
        public bool $noCache = true,
        public bool $noIndex = true,
        public string $templateId = '',
        public string $redirectTarget = '',
        public array $rejectedStrategies = [],
        public array $diagnostics = [],
    ) {
    }

    public static function none(): self
    {
        return new self(
            ChallengeType::None,
            false,
            DecisionReasonCode::PublicAllow,
            ChallengePresentationType::None,
            ChallengeStrategyId::None,
            ChallengeReasonCode::ChallengeNotRequired,
            [],
            true,
            false,
            200,
            false,
            false,
            '',
            '',
            [],
            ['path' => 'none'],
        );
    }

    public static function denied(DecisionReasonCode $reason = DecisionReasonCode::DefaultPolicyDeny): self
    {
        return new self(
            ChallengeType::Denied,
            false,
            $reason,
            ChallengePresentationType::HtmlDenied,
            ChallengeStrategyId::Denied,
            ChallengeReasonCode::AccessDenied,
            [],
            false,
            true,
            403,
            true,
            true,
            'denied',
            '',
            [],
            ['path' => 'denied'],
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
            'cookie', 'recovery_code', 'nonce_raw', 'private_key',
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
