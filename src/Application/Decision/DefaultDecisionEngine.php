<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Decision;

use WPAccessPolicyManager\Application\Policy\PolicyEvaluator;
use WPAccessPolicyManager\Application\Policy\PolicySnapshotRepository;
use WPAccessPolicyManager\Application\Trace\EvaluationTraceContext;
use WPAccessPolicyManager\Domain\Decision\AccessDecision;
use WPAccessPolicyManager\Domain\Decision\AuthenticationDecision;
use WPAccessPolicyManager\Domain\Decision\AuthorizationResult;
use WPAccessPolicyManager\Domain\Decision\ChallengeDecision;
use WPAccessPolicyManager\Domain\Decision\DecisionOutcome;
use WPAccessPolicyManager\Domain\Decision\DecisionReasonCode;
use WPAccessPolicyManager\Domain\Decision\PolicyEvaluationResult;
use WPAccessPolicyManager\Domain\Decision\PolicyMatchResult;
use WPAccessPolicyManager\Domain\Decision\PolicyMatchStatus;
use WPAccessPolicyManager\Domain\Request\RequestContext;
use WPAccessPolicyManager\Domain\Trace\TraceEngine;
use WPAccessPolicyManager\Domain\Trace\TraceEventType;

/**
 * Production Decision Engine — sole structured authorization entry point.
 *
 * Short-circuit: Allow, Deny, ChallengeRequired, ObserveOnlyAllow, ConfigurationError are definitive.
 * Continue only when a policy does not match (continueEvaluation).
 *
 * Default Policy is evaluated last and is excluded from the ordered non-default list.
 * Does not emit HTTP, cookies, redirects, or HTML.
 * Optional EvaluationTrace events when EvaluationTraceContext is active.
 */
final class DefaultDecisionEngine implements DecisionEngine
{
    public function __construct(
        private readonly PolicySnapshotRepository $policies,
        private readonly PolicyEvaluator $evaluator,
        private readonly EvaluationTraceContext $trace = new EvaluationTraceContext(),
    ) {
    }

    public function decide(RequestContext $context): AccessDecision
    {
        try {
            if ($this->trace->isEnabled()) {
                $this->trace->record(
                    TraceEventType::RequestStarted,
                    TraceEngine::Decision,
                    sprintf('%s %s%s', $context->method, $context->hostname->value, $context->path->value),
                    diagnostics: [
                        'host' => $context->hostname->value,
                        'path' => $context->path->value,
                        'method' => $context->method,
                        'logged_in' => $context->user->isLoggedIn,
                        'observe' => $context->globalObserve,
                    ],
                );
            }

            $decision = $this->decideInternal($context);
            $this->recordOutcome($decision);

            return $decision;
        } catch (\Throwable $e) {
            if ($this->trace->isEnabled()) {
                $this->trace->record(
                    TraceEventType::ConfigurationWarning,
                    TraceEngine::Decision,
                    'Evaluation failure',
                    DecisionReasonCode::InvalidPolicyConfiguration->value,
                    diagnostics: ['error_class' => $e::class],
                );
            }

            // Preserve fail-closed posture for unexpected evaluation failures.
            return new AccessDecision(
                DecisionOutcome::ConfigurationError,
                PolicyMatchResult::none(),
                false,
                false,
                false,
                [],
                AuthenticationDecision::notRequired(),
                new AuthorizationResult(false, DecisionReasonCode::InvalidPolicyConfiguration),
                ChallengeDecision::none(),
                false,
                DecisionReasonCode::InvalidPolicyConfiguration,
                'Evaluation failure',
                0,
                0,
                '',
                $this->trace->activeId(),
                [],
                [
                    'decision_path' => 'unexpected_failure',
                    'error_class' => $e::class,
                ],
            );
        }
    }

    private function decideInternal(RequestContext $context): AccessDecision
    {
        $all = $this->policies->findEnabledInEvaluationOrder();
        $ordered = [];
        $default = null;
        foreach ($all as $snapshot) {
            if ($snapshot->isDefault) {
                $default ??= $snapshot;
                continue;
            }
            $ordered[] = $snapshot;
        }
        $default ??= $this->policies->findDefaultPolicy();

        $evaluated = [];
        foreach ($ordered as $policy) {
            if ($this->trace->isEnabled()) {
                $this->trace->record(
                    TraceEventType::PolicyLoaded,
                    TraceEngine::Decision,
                    'Evaluating policy: ' . $policy->name,
                    diagnostics: ['policy_id' => $policy->id->id, 'policy_name' => $policy->name],
                );
            }

            if (! $policy->isActiveForEvaluation($context->timestamp)) {
                $evaluated[] = [
                    'id' => $policy->id->id,
                    'name' => $policy->name,
                    'matched' => false,
                    'status' => $policy->status->value,
                    'observe_only' => $policy->observeOnly,
                    'skipped' => 'inactive',
                ];
                if ($this->trace->isEnabled()) {
                    $this->trace->record(
                        TraceEventType::PolicySkipped,
                        TraceEngine::Decision,
                        'Policy skipped (inactive): ' . $policy->name,
                        diagnostics: ['policy_id' => $policy->id->id, 'policy_name' => $policy->name, 'skipped' => 'inactive'],
                    );
                }
                continue;
            }

            $t0 = $this->trace->isEnabled() ? hrtime(true) : 0;
            $result = $this->evaluator->evaluate($policy, $context);
            $duration = $this->trace->isEnabled() ? (hrtime(true) - $t0) / 1e6 : null;

            $evaluated[] = [
                'id' => $policy->id->id,
                'name' => $policy->name,
                'matched' => $result->matched,
                'status' => $policy->status->value,
                'observe_only' => $policy->observeOnly,
            ];

            if ($result->continueEvaluation || ! $result->matched) {
                if ($this->trace->isEnabled()) {
                    $this->trace->record(
                        TraceEventType::PolicyNoMatch,
                        TraceEngine::Decision,
                        'Policy did not match: ' . $policy->name,
                        $result->reasonCode->value,
                        $duration,
                        ['policy_id' => $policy->id->id, 'policy_name' => $policy->name],
                    );
                }
                continue;
            }

            if ($this->trace->isEnabled()) {
                $this->trace->record(
                    TraceEventType::PolicyMatched,
                    TraceEngine::Decision,
                    'Matched policy: ' . $policy->name,
                    $result->reasonCode->value,
                    $duration,
                    [
                        'policy_id' => $policy->id->id,
                        'policy_name' => $policy->name,
                        'scope_note' => sprintf(
                            'Hostname %s and path %s were evaluated against this policy\'s conditions.',
                            $context->hostname->value,
                            $context->path->value,
                        ),
                    ],
                );
            }

            return $this->toAccessDecision($result, $evaluated, false, 'first_match', $context);
        }

        if ($default !== null) {
            if ($this->trace->isEnabled()) {
                $this->trace->record(
                    TraceEventType::PolicyLoaded,
                    TraceEngine::Decision,
                    'Evaluating default policy: ' . $default->name,
                    diagnostics: ['policy_id' => $default->id->id, 'policy_name' => $default->name, 'is_default' => true],
                );
            }
            $result = $this->evaluator->evaluate($default, $context);
            $evaluated[] = [
                'id' => $default->id->id,
                'name' => $default->name,
                'matched' => $result->matched,
                'status' => $default->status->value,
                'observe_only' => $default->observeOnly,
            ];

            if ($result->matched && $result->definitiveDecision) {
                if ($this->trace->isEnabled()) {
                    $this->trace->record(
                        TraceEventType::PolicyMatched,
                        TraceEngine::Decision,
                        'Matched default policy: ' . $default->name,
                        $result->reasonCode->value,
                        diagnostics: [
                            'policy_id' => $default->id->id,
                            'policy_name' => $default->name,
                            'is_default' => true,
                        ],
                    );
                }

                return $this->toAccessDecision($result, $evaluated, true, 'default_policy', $context);
            }
        }

        return new AccessDecision(
            DecisionOutcome::Allow,
            PolicyMatchResult::none(),
            false,
            false,
            false,
            [],
            AuthenticationDecision::notRequired(),
            AuthorizationResult::allowAll(),
            ChallengeDecision::none(),
            false,
            DecisionReasonCode::PolicyNotMatched,
            '',
            0,
            0,
            '',
            $this->trace->activeId(),
            [],
            [
                'evaluated_count' => count($evaluated),
                'evaluated' => $evaluated,
                'decision_path' => 'no_match',
                'default_policy_used' => false,
                'matched_policy_id' => null,
                'matched_policy_name' => '',
                'host' => $context->hostname->value,
                'path' => $context->path->value,
                'reason_codes' => [DecisionReasonCode::PolicyNotMatched->value],
            ],
        );
    }

    /**
     * @param list<array<string, mixed>> $evaluated
     */
    private function toAccessDecision(
        PolicyEvaluationResult $result,
        array $evaluated,
        bool $usedDefault,
        string $path,
        RequestContext $context,
    ): AccessDecision {
        $policy = $result->policy;
        $match = new PolicyMatchResult(
            $usedDefault || $policy->isDefault ? PolicyMatchStatus::DefaultPolicy : PolicyMatchStatus::Matched,
            $policy->id->id,
            $policy->name,
            $policy->isDefault,
            $result->observeMode || $policy->observeOnly,
        );

        $diagnostics = array_merge($result->diagnostics, [
            'evaluated_count' => count($evaluated),
            'evaluated' => $evaluated,
            'decision_path' => $path,
            'default_policy_used' => $usedDefault || $policy->isDefault,
            'matched_policy_id' => $policy->id->id,
            'matched_policy_name' => $policy->name,
            'host' => $context->hostname->value,
            'path' => $context->path->value,
            'reason_codes' => array_map(
                static fn (DecisionReasonCode $code): string => $code->value,
                $result->reasonCodes !== [] ? $result->reasonCodes : [$result->reasonCode],
            ),
        ]);

        return new AccessDecision(
            $result->outcome,
            $match,
            true,
            $usedDefault || $policy->isDefault,
            $result->authentication->required,
            $result->authentication->requiredMethods,
            $result->authentication,
            $result->authorization,
            $result->challenge,
            $result->observeMode,
            $result->reasonCode,
            '',
            $policy->behavior->sessionDuration,
            $policy->behavior->idleTimeout,
            $policy->behavior->redirect,
            $this->trace->activeId(),
            $result->warnings,
            $diagnostics,
            $policy,
            $result->createWordpressSession,
        );
    }

    private function recordOutcome(AccessDecision $decision): void
    {
        if (! $this->trace->isEnabled()) {
            return;
        }

        $type = match ($decision->outcome) {
            DecisionOutcome::Allow, DecisionOutcome::ObserveOnlyAllow => TraceEventType::AccessGranted,
            DecisionOutcome::Deny, DecisionOutcome::ConfigurationError => TraceEventType::AccessDenied,
            DecisionOutcome::ChallengeRequired => TraceEventType::ChallengeRequired,
        };

        $this->trace->record(
            $type,
            TraceEngine::Decision,
            match ($type) {
                TraceEventType::AccessGranted => 'Access granted',
                TraceEventType::AccessDenied => 'Access denied',
                TraceEventType::ChallengeRequired => 'Challenge required',
                default => 'Evaluation completed',
            },
            $decision->reasonCode->value,
            diagnostics: [
                'outcome' => $decision->outcome->value,
                'matched_policy_id' => $decision->match->policyId,
                'matched_policy_name' => $decision->match->policyName,
            ],
        );

        $this->trace->record(
            TraceEventType::EvaluationCompleted,
            TraceEngine::Decision,
            'Evaluation completed',
            $decision->reasonCode->value,
            diagnostics: ['outcome' => $decision->outcome->value],
        );
    }
}
