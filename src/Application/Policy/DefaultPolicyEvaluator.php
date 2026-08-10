<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Policy;

use WPAccessPolicyManager\Domain\Behavior\DefaultAction;
use WPAccessPolicyManager\Domain\Decision\AuthenticationDecision;
use WPAccessPolicyManager\Domain\Decision\AuthorizationResult;
use WPAccessPolicyManager\Domain\Decision\ChallengeDecision;
use WPAccessPolicyManager\Domain\Decision\DecisionOutcome;
use WPAccessPolicyManager\Domain\Decision\DecisionReasonCode;
use WPAccessPolicyManager\Domain\Decision\PolicyEvaluationResult;
use WPAccessPolicyManager\Domain\Decision\PolicyEvaluationWarning;
use WPAccessPolicyManager\Domain\Policy\PolicySnapshot;
use WPAccessPolicyManager\Domain\Request\RequestContext;
use WPAccessPolicyManager\Application\Authentication\AuthenticationEvaluationPort;
use WPAccessPolicyManager\Application\Authorization\AuthorizationEvaluationPort;
use WPAccessPolicyManager\Application\Challenge\ChallengeSelectionPort;

/**
 * Evaluates one PolicySnapshot against one RequestContext.
 * Never touches HTTP, cookies, or persistence.
 *
 * Challenge phase: PolicySnapshot (+ RequestContext) → ChallengeManager (via port) → ChallengeDecision.
 * No HTML / redirects / cookies here.
 */
final class DefaultPolicyEvaluator implements PolicyEvaluator
{
    public function __construct(
        private readonly PolicyMatchPort $matcher,
        private readonly AuthenticationEvaluationPort $authentication,
        private readonly AuthorizationEvaluationPort $authorization,
        private readonly ChallengeSelectionPort $challenge,
    ) {
    }

    public function evaluate(PolicySnapshot $policy, RequestContext $context): PolicyEvaluationResult
    {
        $warnings = $policy->mappingWarnings;

        if (! $this->matcher->matches($policy, $context)) {
            return new PolicyEvaluationResult(
                $policy,
                false,
                true,
                false,
                DecisionOutcome::Allow,
                DecisionReasonCode::PolicyNotMatched,
                AuthenticationDecision::notRequired(),
                AuthorizationResult::allowAll(),
                ChallengeDecision::none(),
                false,
                $warnings,
                [DecisionReasonCode::PolicyNotMatched],
                ['path' => 'scope_no_match'],
            );
        }

        $observe = $policy->observeOnly || $context->globalObserve;
        if ($observe) {
            $would = $this->coarseWouldOutcome($policy);
            $reason = match ($would) {
                DecisionOutcome::Deny => DecisionReasonCode::ObserveModeWouldDeny,
                DecisionOutcome::ChallengeRequired => DecisionReasonCode::ObserveModeWouldChallenge,
                default => DecisionReasonCode::ObserveModeAllow,
            };

            return new PolicyEvaluationResult(
                $policy,
                true,
                false,
                true,
                DecisionOutcome::ObserveOnlyAllow,
                $reason,
                AuthenticationDecision::notRequired(),
                AuthorizationResult::allowAll(),
                ChallengeDecision::none(),
                true,
                $warnings,
                [$reason],
                [
                    'path' => 'observe',
                    'would_outcome' => $would->value,
                ],
            );
        }

        if ($policy->isDefault) {
            return $this->evaluateDefault($policy, $warnings);
        }

        $authn = $this->authentication->evaluate($policy, $context);

        if ($authn['public_allow']) {
            return new PolicyEvaluationResult(
                $policy,
                true,
                false,
                true,
                DecisionOutcome::Allow,
                DecisionReasonCode::PublicAllow,
                $authn['decision'],
                AuthorizationResult::allowAll(),
                ChallengeDecision::none(),
                false,
                $warnings,
                [DecisionReasonCode::PublicAllow],
                ['path' => 'public_allow'],
            );
        }

        if ($authn['session_ok']) {
            return new PolicyEvaluationResult(
                $policy,
                true,
                false,
                true,
                DecisionOutcome::Allow,
                DecisionReasonCode::SessionValid,
                $authn['decision'],
                AuthorizationResult::allowAll(),
                ChallengeDecision::none(),
                false,
                $warnings,
                [DecisionReasonCode::SessionValid],
                ['path' => 'session_valid'],
            );
        }

        if ($authn['wordpress_candidate']) {
            $authz = $this->authorization->evaluateForWordpressLogin($policy, $context);
            if ($authz->allowed) {
                return new PolicyEvaluationResult(
                    $policy,
                    true,
                    false,
                    true,
                    DecisionOutcome::Allow,
                    DecisionReasonCode::AuthenticationSatisfied,
                    AuthenticationDecision::simple(
                        true,
                        true,
                        $policy->authentication->methods,
                        $policy->authentication->methods,
                        DecisionReasonCode::AuthenticationSatisfied,
                    ),
                    $authz,
                    ChallengeDecision::none(),
                    false,
                    $warnings,
                    [DecisionReasonCode::AuthenticationSatisfied, $authz->reasonCode],
                    ['path' => 'wordpress_short_circuit'],
                    true,
                );
            }
            // Logged-in WordPress user failed authorization: deny (do not redirect to wp-login).
            return new PolicyEvaluationResult(
                $policy,
                true,
                false,
                true,
                DecisionOutcome::Deny,
                DecisionReasonCode::UserNotAuthorized,
                $authn['decision'],
                $authz,
                ChallengeDecision::none(),
                false,
                $warnings,
                [DecisionReasonCode::UserNotAuthorized, $authz->reasonCode],
                [
                    'path' => 'wordpress_authz_denied',
                    'authz_detail' => $authz->detail,
                ],
            );
        }

        $challenge = $this->challenge->selectChallenge($policy, $context);

        return new PolicyEvaluationResult(
            $policy,
            true,
            false,
            true,
            DecisionOutcome::ChallengeRequired,
            DecisionReasonCode::AuthenticationRequired,
            $authn['decision'],
            AuthorizationResult::allowAll(),
            $challenge,
            false,
            $warnings,
            [DecisionReasonCode::AuthenticationRequired],
            ['path' => 'challenge'],
        );
    }

    /**
     * @param list<PolicyEvaluationWarning> $warnings
     */
    private function evaluateDefault(PolicySnapshot $policy, array $warnings): PolicyEvaluationResult
    {
        if ($policy->behavior->defaultAction === DefaultAction::Deny) {
            return new PolicyEvaluationResult(
                $policy,
                true,
                false,
                true,
                DecisionOutcome::Deny,
                DecisionReasonCode::DefaultPolicyDeny,
                AuthenticationDecision::notRequired(),
                new AuthorizationResult(false, DecisionReasonCode::DefaultPolicyDeny),
                ChallengeDecision::denied(DecisionReasonCode::DefaultPolicyDeny),
                false,
                $warnings,
                [DecisionReasonCode::DefaultPolicyDeny],
                ['path' => 'default_deny'],
            );
        }

        return new PolicyEvaluationResult(
            $policy,
            true,
            false,
            true,
            DecisionOutcome::Allow,
            DecisionReasonCode::DefaultPolicyAllow,
            AuthenticationDecision::notRequired(),
            AuthorizationResult::allowAll(),
            ChallengeDecision::none(),
            false,
            $warnings,
            [DecisionReasonCode::DefaultPolicyAllow],
            ['path' => 'default_allow'],
        );
    }

    private function coarseWouldOutcome(PolicySnapshot $policy): DecisionOutcome
    {
        if ($policy->isDefault) {
            return $policy->behavior->defaultAction === DefaultAction::Deny
                ? DecisionOutcome::Deny
                : DecisionOutcome::Allow;
        }

        if ($policy->authentication->methods === [] && $policy->authorization->isAllowAll()) {
            return DecisionOutcome::Allow;
        }

        return DecisionOutcome::ChallengeRequired;
    }
}
