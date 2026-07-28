<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Decision;

use WPAccessPolicyManager\Domain\Policy\PolicySnapshot;

/**
 * Per-policy evaluation result produced by PolicyEvaluator.
 *
 * @param list<PolicyEvaluationWarning> $warnings
 * @param list<DecisionReasonCode> $reasonCodes
 * @param array<string, mixed> $diagnostics
 */
final readonly class PolicyEvaluationResult
{
    /**
     * @param list<PolicyEvaluationWarning> $warnings
     * @param list<DecisionReasonCode> $reasonCodes
     * @param array<string, mixed> $diagnostics
     */
    public function __construct(
        public PolicySnapshot $policy,
        public bool $matched,
        public bool $continueEvaluation,
        public bool $definitiveDecision,
        public DecisionOutcome $outcome,
        public DecisionReasonCode $reasonCode,
        public AuthenticationDecision $authentication,
        public AuthorizationResult $authorization,
        public ChallengeDecision $challenge,
        public bool $observeMode,
        public array $warnings = [],
        public array $reasonCodes = [],
        public array $diagnostics = [],
        public bool $createWordpressSession = false,
    ) {
    }
}
