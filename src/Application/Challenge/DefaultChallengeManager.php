<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Challenge;

use WPAccessPolicyManager\Domain\Challenge\ChallengeSelectionContext;
use WPAccessPolicyManager\Domain\Decision\AccessDecision;
use WPAccessPolicyManager\Domain\Decision\ChallengeDecision;
use WPAccessPolicyManager\Domain\Decision\DecisionOutcome;
use WPAccessPolicyManager\Domain\Policy\PolicySnapshot;
use WPAccessPolicyManager\Domain\Request\RequestContext;
use WPAccessPolicyManager\Application\Trace\EvaluationTraceContext;
use WPAccessPolicyManager\Domain\Trace\TraceEngine;
use WPAccessPolicyManager\Domain\Trace\TraceEventType;

/**
 * Production Challenge Manager — selects presentation intent only (no HTML/HTTP).
 *
 * Selection precedence (first supporting strategy wins):
 * 1. None — allow / observe
 * 2. Denied — hard deny presentation
 * 3. Password / Passkey / WordpressLogin — single configured method
 * 4. MultiMethod — empty, multi, or other method IDs
 *
 * Preserves historical challenge type mapping for authentication challenges.
 */
final class DefaultChallengeManager implements ChallengeManager
{
    public function __construct(
        private readonly ChallengeStrategyRegistry $registry,
        private readonly EvaluationTraceContext $trace = new EvaluationTraceContext(),
    ) {
    }

    public function selectChallenge(
        AccessDecision $decision,
        RequestContext $context,
    ): ChallengeDecision {
        $policy = $decision->policy;
        $outcome = $decision->outcome;

        if ($policy === null) {
            if ($outcome === DecisionOutcome::Deny) {
                return $this->select(new ChallengeSelectionContext(
                    DecisionOutcome::Deny,
                    [],
                    \WPAccessPolicyManager\Domain\Authentication\AuthenticationLogic::Any,
                    null,
                    $context,
                ));
            }

            return ChallengeDecision::none();
        }

        $ctx = new ChallengeSelectionContext(
            $outcome === DecisionOutcome::ChallengeRequired
                ? DecisionOutcome::ChallengeRequired
                : ($outcome === DecisionOutcome::Deny ? DecisionOutcome::Deny : DecisionOutcome::Allow),
            $policy->authentication->methods,
            $policy->authentication->logic,
            $policy->id->id,
            $context,
            $decision->authentication,
            $decision->authorization->decision,
            $context->authentication->satisfiedMethods,
            $decision->observeMode,
        );

        return $this->select($ctx);
    }

    /**
     * PolicyEvaluator path — authentication challenge for a matched policy.
     */
    public function selectForPolicy(
        PolicySnapshot $policy,
        RequestContext $context,
    ): ChallengeDecision {
        return $this->select(ChallengeSelectionContext::forPolicyChallenge($policy, $context));
    }

    private function select(ChallengeSelectionContext $context): ChallengeDecision
    {
        $t0 = $this->trace->isEnabled() ? hrtime(true) : 0;
        $decision = $this->selectInternal($context);
        if ($this->trace->isEnabled() && $decision->type->value !== 'none') {
            $this->trace->record(
                TraceEventType::ChallengeSelected,
                TraceEngine::Challenge,
                'Challenge selected: ' . $decision->type->value,
                $decision->reasonCode->value,
                (hrtime(true) - $t0) / 1e6,
                [
                    'strategy' => $decision->strategyId->value,
                    'presentation' => $decision->presentationType->value,
                    'rejected_strategies' => $decision->rejectedStrategies,
                ],
            );
        }

        return $decision;
    }

    private function selectInternal(ChallengeSelectionContext $context): ChallengeDecision
    {
        $rejected = [];
        foreach ($this->registry->allInOrder() as $strategy) {
            if (! $strategy->supports($context)) {
                $rejected[] = $strategy->id()->value;
                continue;
            }

            $decision = $strategy->select($context);
            $diagnostics = ChallengeDecision::assertSafeDiagnostics(array_merge(
                $decision->diagnostics,
                [
                    'selected_strategy' => $strategy->id()->value,
                    'rejected_strategies' => $rejected,
                ],
            ));

            return new ChallengeDecision(
                $decision->type,
                $decision->shouldRender,
                $decision->reasonCode,
                $decision->presentationType,
                $decision->strategyId,
                $decision->challengeReasonCode,
                $decision->candidateMethods,
                $decision->retryPermitted,
                $decision->recoveryAvailable,
                $decision->httpStatus,
                $decision->noCache,
                $decision->noIndex,
                $decision->templateId,
                $decision->redirectTarget,
                $rejected,
                $diagnostics,
            );
        }

        // Should not happen — MultiMethod is catch-all for ChallengeRequired.
        return new ChallengeDecision(
            \WPAccessPolicyManager\Domain\Decision\ChallengeType::MultiMethod,
            true,
            \WPAccessPolicyManager\Domain\Decision\DecisionReasonCode::AuthenticationRequired,
            \WPAccessPolicyManager\Domain\Challenge\ChallengePresentationType::HtmlChallenge,
            \WPAccessPolicyManager\Domain\Challenge\ChallengeStrategyId::MultiMethod,
            \WPAccessPolicyManager\Domain\Challenge\ChallengeReasonCode::MultiMethodChallengeSelected,
            [],
            true,
            true,
            401,
            true,
            true,
            'challenge_multi',
            '',
            $rejected,
            ChallengeDecision::assertSafeDiagnostics([
                'path' => 'fallback_multi',
                'rejected_strategies' => $rejected,
            ]),
        );
    }
}
