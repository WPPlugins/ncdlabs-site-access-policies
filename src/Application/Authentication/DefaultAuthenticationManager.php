<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Authentication;

use WPAccessPolicyManager\Application\Session\SessionVerificationPort;
use WPAccessPolicyManager\Domain\Authentication\AuthenticatedIdentity;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationDecisionStatus;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationLogic;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethodId;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethodRequirement;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethodResult;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethodStatus;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationReasonCode;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationRequirement;
use WPAccessPolicyManager\Domain\Decision\AuthenticationDecision;
use WPAccessPolicyManager\Domain\Decision\DecisionReasonCode;
use WPAccessPolicyManager\Domain\Request\RequestContext;
use WPAccessPolicyManager\Application\Trace\EvaluationTraceContext;
use WPAccessPolicyManager\Domain\Trace\TraceEngine;
use WPAccessPolicyManager\Domain\Trace\TraceEventType;

/**
 * Production Authentication Manager.
 *
 * Preserves historical passive authentication semantics:
 * public allow → session → wordpress_candidate (ANY only) → challenge.
 * Does not verify passwords/passkeys; submission stays in REST handlers.
 *
 * Evaluation order for configured methods: wordpress_login → password → passkey → remaining alpha.
 */
final class DefaultAuthenticationManager implements AuthenticationManager
{
    public function __construct(
        private readonly AuthenticationMethodRegistry $registry,
        private readonly ?SessionVerificationPort $sessions = null,
        private readonly EvaluationTraceContext $trace = new EvaluationTraceContext(),
    ) {
    }

    public function evaluate(
        AuthenticationRequirement $requirement,
        RequestContext $context,
        AuthenticationEvaluationContext $evaluationContext = new AuthenticationEvaluationContext(),
    ): AuthenticationDecision {
        $t0 = $this->trace->isEnabled() ? hrtime(true) : 0;
        $decision = $this->evaluateInternal($requirement, $context, $evaluationContext);
        if ($this->trace->isEnabled()) {
            $msg = 'Authentication evaluated';
            if ($decision->publicAllow) {
                $msg = 'Public allow (no authentication required)';
            } elseif ($decision->sessionUsed) {
                $msg = 'Authentication satisfied using a plugin session';
            } elseif ($decision->satisfied) {
                $msg = 'Authentication satisfied';
            } elseif ($decision->required) {
                $msg = 'Authentication required';
            }
            $this->trace->record(
                TraceEventType::AuthenticationEvaluated,
                TraceEngine::Authentication,
                $msg,
                $decision->authenticationReasonCode->value ?? $decision->reasonCode->value,
                (hrtime(true) - $t0) / 1e6,
                [
                    'required' => $decision->required,
                    'satisfied' => $decision->satisfied,
                    'session_used' => $decision->sessionUsed,
                    'public_allow' => $decision->publicAllow,
                    'wordpress_candidate' => $decision->wordpressCandidate,
                ],
            );
        }

        return $decision;
    }

    private function evaluateInternal(
        AuthenticationRequirement $requirement,
        RequestContext $context,
        AuthenticationEvaluationContext $evaluationContext,
    ): AuthenticationDecision {
        // 1) Public allow — empty configured methods + allow_all authz.
        if ($requirement->isEmpty() && $evaluationContext->authorizationAllowAll) {
            return AuthenticationDecision::notRequired();
        }

        // 2) Existing plugin session for this policy.
        $policyId = $evaluationContext->policyId;
        $sessionOk = $this->sessions !== null
            && $policyId > 0
            && $this->sessions->isValidForPolicy($context, $policyId);

        if ($sessionOk) {
            return new AuthenticationDecision(
                AuthenticationDecisionStatus::Satisfied,
                true,
                true,
                $requirement->logic,
                $requirement->methods,
                $requirement->methods,
                [],
                [],
                true,
                false,
                false,
                false,
                DecisionReasonCode::SessionValid,
                AuthenticationReasonCode::SessionValid,
                null,
                [
                    'path' => 'session_valid',
                    'policy_id' => $policyId,
                    'logic' => $requirement->logic->value,
                ],
            );
        }

        // Unknown persisted method strings: never grant access.
        if ($requirement->unknownMethods !== []) {
            return new AuthenticationDecision(
                AuthenticationDecisionStatus::UnsupportedConfiguration,
                true,
                false,
                $requirement->logic,
                $requirement->methods,
                [],
                $requirement->methods,
                [],
                false,
                true,
                false,
                false,
                DecisionReasonCode::AuthenticationRequired,
                AuthenticationReasonCode::UnknownMethod,
                null,
                [
                    'path' => 'unknown_methods',
                    'unknown_methods' => $requirement->unknownMethods,
                ],
                ['Unknown authentication method IDs in policy configuration'],
            );
        }

        $methodResults = $this->evaluateMethods($requirement, $context, $policyId);
        $aggregated = $this->aggregate($requirement, $methodResults);

        // wordpress_candidate (historical): WP logged in, method allowed (or empty list), NOT auth_mode=all.
        // Overall decision.satisfied stays false here — PolicyEvaluator runs authz on the candidate.
        // Plugin session (above) is the only passive grant short-circuit that skips authz.
        $wpAllowed = $requirement->methods === []
            || in_array(AuthenticationMethodId::WordpressLogin, $requirement->methods, true);
        $wordpressCandidate = $context->user->isLoggedIn
            && $wpAllowed
            && ! $requirement->requiresAll();

        // Preserve historical overall authn booleans for PolicyEvaluator.
        // Method-level results + aggregate metadata remain for diagnostics.
        return new AuthenticationDecision(
            AuthenticationDecisionStatus::ChallengeRequired,
            true,
            false,
            $requirement->logic,
            $requirement->methods,
            $aggregated['satisfied_methods'],
            $aggregated['unsatisfied_methods'] !== []
                ? $aggregated['unsatisfied_methods']
                : $requirement->methods,
            $methodResults,
            false,
            true,
            $wordpressCandidate,
            false,
            DecisionReasonCode::AuthenticationRequired,
            $aggregated['auth_reason'],
            $this->pickIdentity($methodResults),
            [
                'path' => 'methods',
                'logic' => $requirement->logic->value,
                'configured_methods' => array_map(
                    static fn (AuthenticationMethodId $id): string => $id->value,
                    $requirement->methods,
                ),
                'evaluation_order' => array_map(
                    static fn (AuthenticationMethodResult $r): string => $r->methodId->value,
                    $methodResults,
                ),
                'aggregate_status' => $aggregated['status']->value,
                'aggregate_satisfied' => $aggregated['satisfied'],
                'wordpress_candidate' => $wordpressCandidate,
                'wordpress_logged_in' => $context->user->isLoggedIn,
            ],
            $aggregated['warnings'],
        );
    }

    /**
     * @return list<AuthenticationMethodResult>
     */
    private function evaluateMethods(
        AuthenticationRequirement $requirement,
        RequestContext $context,
        int $policyId,
    ): array {
        if ($requirement->methods === []) {
            return [];
        }

        $ordered = $this->registry->sortForEvaluation($requirement->methods);
        $results = [];
        $anySatisfied = false;

        foreach ($ordered as $id) {
            if ($requirement->logic === AuthenticationLogic::Any && $anySatisfied) {
                $results[] = new AuthenticationMethodResult(
                    $id,
                    AuthenticationMethodStatus::Skipped,
                    false,
                    false,
                    AuthenticationReasonCode::AnyMethodSatisfied,
                    null,
                    '',
                    ['skipped' => true, 'reason' => 'any_already_satisfied'],
                );
                continue;
            }

            $method = $this->registry->get($id);
            if ($method === null) {
                $results[] = AuthenticationMethodResult::unsupported(
                    $id,
                    'Authentication method is not registered for passive evaluation',
                );
                continue;
            }

            $slice = new AuthenticationMethodRequirement(
                $id,
                $requirement->logic,
                $policyId > 0 ? $policyId : null,
                $requirement->passwordId,
            );

            try {
                $result = $method->evaluate($slice, $context);
            } catch (\Throwable) {
                $results[] = new AuthenticationMethodResult(
                    $id,
                    AuthenticationMethodStatus::Error,
                    false,
                    false,
                    AuthenticationReasonCode::AuthenticationConfigurationInvalid,
                    null,
                    '',
                    ['error_category' => 'method_exception'],
                    ['Authentication method evaluation failed'],
                );
                continue;
            }

            $results[] = $result;
            if ($result->satisfied) {
                $anySatisfied = true;
            }
        }

        return $results;
    }

    /**
     * @param list<AuthenticationMethodResult> $methodResults
     * @return array{
     *   status: AuthenticationDecisionStatus,
     *   satisfied: bool,
     *   challenge_required: bool,
     *   satisfied_methods: list<AuthenticationMethodId>,
     *   unsatisfied_methods: list<AuthenticationMethodId>,
     *   decision_reason: DecisionReasonCode,
     *   auth_reason: AuthenticationReasonCode,
     *   warnings: list<string>
     * }
     */
    private function aggregate(AuthenticationRequirement $requirement, array $methodResults): array
    {
        $satisfiedMethods = [];
        $unsatisfiedMethods = [];
        $unsupportedCount = 0;
        $challengeable = false;
        $warnings = [];

        foreach ($methodResults as $result) {
            if ($result->satisfied) {
                $satisfiedMethods[] = $result->methodId;
            } elseif ($result->status !== AuthenticationMethodStatus::Skipped) {
                $unsatisfiedMethods[] = $result->methodId;
            }
            if (
                $result->status === AuthenticationMethodStatus::Unsupported
                || $result->status === AuthenticationMethodStatus::Invalid
                || $result->status === AuthenticationMethodStatus::Error
            ) {
                ++$unsupportedCount;
            }
            if ($result->challengeRequired) {
                $challengeable = true;
            }
            foreach ($result->warnings as $warning) {
                $warnings[] = $warning;
            }
        }

        if ($requirement->methods === []) {
            return [
                'status' => AuthenticationDecisionStatus::ChallengeRequired,
                'satisfied' => false,
                'challenge_required' => true,
                'satisfied_methods' => [],
                'unsatisfied_methods' => [],
                'decision_reason' => DecisionReasonCode::AuthenticationRequired,
                'auth_reason' => AuthenticationReasonCode::AuthenticationRequired,
                'warnings' => $warnings,
            ];
        }

        $allUnsupported = $unsupportedCount === count($methodResults) && $methodResults !== [];

        if ($requirement->logic === AuthenticationLogic::All) {
            $allOk = count($satisfiedMethods) === count($requirement->methods);
            if ($allOk) {
                return [
                    'status' => AuthenticationDecisionStatus::Satisfied,
                    'satisfied' => true,
                    'challenge_required' => false,
                    'satisfied_methods' => $satisfiedMethods,
                    'unsatisfied_methods' => [],
                    'decision_reason' => DecisionReasonCode::AuthenticationSatisfied,
                    'auth_reason' => AuthenticationReasonCode::AllMethodsSatisfied,
                    'warnings' => $warnings,
                ];
            }
            if ($allUnsupported) {
                return [
                    'status' => AuthenticationDecisionStatus::UnsupportedConfiguration,
                    'satisfied' => false,
                    'challenge_required' => true,
                    'satisfied_methods' => $satisfiedMethods,
                    'unsatisfied_methods' => $unsatisfiedMethods,
                    'decision_reason' => DecisionReasonCode::AuthenticationRequired,
                    'auth_reason' => AuthenticationReasonCode::AuthenticationMethodUnsupported,
                    'warnings' => $warnings,
                ];
            }

            return [
                'status' => $challengeable
                    ? AuthenticationDecisionStatus::ChallengeRequired
                    : AuthenticationDecisionStatus::Unsatisfied,
                'satisfied' => false,
                'challenge_required' => $challengeable || $unsatisfiedMethods !== [],
                'satisfied_methods' => $satisfiedMethods,
                'unsatisfied_methods' => $unsatisfiedMethods,
                'decision_reason' => DecisionReasonCode::AuthenticationRequired,
                'auth_reason' => $satisfiedMethods !== []
                    ? AuthenticationReasonCode::AuthenticationPartial
                    : AuthenticationReasonCode::NoMethodSatisfied,
                'warnings' => $warnings,
            ];
        }

        // ANY
        if ($satisfiedMethods !== []) {
            return [
                'status' => AuthenticationDecisionStatus::Satisfied,
                'satisfied' => true,
                'challenge_required' => false,
                'satisfied_methods' => $satisfiedMethods,
                'unsatisfied_methods' => $unsatisfiedMethods,
                'decision_reason' => DecisionReasonCode::AuthenticationSatisfied,
                'auth_reason' => AuthenticationReasonCode::AnyMethodSatisfied,
                'warnings' => $warnings,
            ];
        }

        if ($allUnsupported) {
            return [
                'status' => AuthenticationDecisionStatus::UnsupportedConfiguration,
                'satisfied' => false,
                'challenge_required' => true,
                'satisfied_methods' => [],
                'unsatisfied_methods' => $unsatisfiedMethods,
                'decision_reason' => DecisionReasonCode::AuthenticationRequired,
                'auth_reason' => AuthenticationReasonCode::AuthenticationMethodUnsupported,
                'warnings' => $warnings,
            ];
        }

        return [
            'status' => $challengeable
                ? AuthenticationDecisionStatus::ChallengeRequired
                : AuthenticationDecisionStatus::Unsatisfied,
            'satisfied' => false,
            'challenge_required' => true,
            'satisfied_methods' => [],
            'unsatisfied_methods' => $unsatisfiedMethods,
            'decision_reason' => DecisionReasonCode::AuthenticationRequired,
            'auth_reason' => AuthenticationReasonCode::NoMethodSatisfied,
            'warnings' => $warnings,
        ];
    }

    /**
     * @param list<AuthenticationMethodResult> $methodResults
     */
    private function pickIdentity(array $methodResults): ?AuthenticatedIdentity
    {
        foreach ($methodResults as $result) {
            if ($result->satisfied && $result->identity !== null && $result->identity->isNamedUser) {
                return $result->identity;
            }
        }
        foreach ($methodResults as $result) {
            if ($result->satisfied && $result->identity !== null) {
                return $result->identity;
            }
        }

        return null;
    }
}
