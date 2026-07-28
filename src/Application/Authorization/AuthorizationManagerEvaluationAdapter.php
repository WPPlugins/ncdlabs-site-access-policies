<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Authorization;

use WPAccessPolicyManager\Domain\Decision\AuthenticationDecision;
use WPAccessPolicyManager\Domain\Decision\AuthorizationResult;
use WPAccessPolicyManager\Domain\Policy\PolicySnapshot;
use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Adapts AuthorizationManager to AuthorizationEvaluationPort for PolicyEvaluator.
 */
final class AuthorizationManagerEvaluationAdapter implements AuthorizationEvaluationPort
{
    public function __construct(
        private readonly AuthorizationManager $manager,
    ) {
    }

    public function evaluateForWordpressLogin(
        PolicySnapshot $policy,
        RequestContext $context,
    ): AuthorizationResult {
        // Authentication decision for WP candidate path: required, not overall-satisfied until authz.
        $authentication = AuthenticationDecision::simple(
            true,
            false,
            $policy->authentication->methods,
            [],
            \WPAccessPolicyManager\Domain\Decision\DecisionReasonCode::AuthenticationRequired,
        );
        // Prefer identity from context (manager builds AuthorizationIdentity from user).
        $decision = $this->manager->evaluate(
            $policy->authorization,
            $authentication,
            $context,
        );

        return $decision->toResult();
    }
}
