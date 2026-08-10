<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Decision;

use WPAccessPolicyManager\Domain\Policy\PolicySnapshot;

/**
 * Primary structured access decision. Replaces boolean / opaque string contracts for new code.
 *
 * @param list<\WPAccessPolicyManager\Domain\Authentication\AuthenticationMethodId> $acceptedMethods
 * @param list<PolicyEvaluationWarning> $warnings
 * @param array<string, mixed> $diagnostics Internal only — not for public REST yet.
 */
final readonly class AccessDecision
{
    /**
     * @param list<\WPAccessPolicyManager\Domain\Authentication\AuthenticationMethodId> $acceptedMethods
     * @param list<PolicyEvaluationWarning> $warnings
     * @param array<string, mixed> $diagnostics
     */
    public function __construct(
        public DecisionOutcome $outcome,
        public PolicyMatchResult $match,
        public bool $policyMatched,
        public bool $usedDefaultPolicy,
        public bool $authenticationRequired,
        public array $acceptedMethods,
        public AuthenticationDecision $authentication,
        public AuthorizationResult $authorization,
        public ChallengeDecision $challenge,
        public bool $observeMode,
        public DecisionReasonCode $reasonCode,
        public string $message,
        public int $sessionDuration,
        public int $idleTimeout,
        public string $redirect,
        public ?string $traceId,
        public array $warnings = [],
        public array $diagnostics = [],
        public ?PolicySnapshot $policy = null,
        public bool $createWordpressSession = false,
    ) {
    }

    public function isAllow(): bool
    {
        return $this->outcome === DecisionOutcome::Allow
            || $this->outcome === DecisionOutcome::ObserveOnlyAllow;
    }

    public function isDeny(): bool
    {
        // ConfigurationError must fail closed at presentation boundaries.
        return $this->outcome === DecisionOutcome::Deny
            || $this->outcome === DecisionOutcome::ConfigurationError;
    }

    public function isChallenge(): bool
    {
        return $this->outcome === DecisionOutcome::ChallengeRequired;
    }

    /**
     * Legacy Enforcement string: allow|challenge|deny.
     *
     * @return 'allow'|'challenge'|'deny'
     */
    public function toLegacyEnforcementString(): string
    {
        return match ($this->outcome) {
            DecisionOutcome::ChallengeRequired => 'challenge',
            DecisionOutcome::Deny, DecisionOutcome::ConfigurationError => 'deny',
            default => 'allow',
        };
    }
}
