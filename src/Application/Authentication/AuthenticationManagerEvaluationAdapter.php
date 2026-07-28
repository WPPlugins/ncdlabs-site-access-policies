<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Authentication;

use WPAccessPolicyManager\Domain\Decision\AuthenticationDecision;
use WPAccessPolicyManager\Domain\Policy\PolicySnapshot;
use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Adapts AuthenticationManager to AuthenticationEvaluationPort shape used by PolicyEvaluator.
 */
final class AuthenticationManagerEvaluationAdapter implements AuthenticationEvaluationPort
{
    public function __construct(
        private readonly AuthenticationManager $manager,
    ) {
    }

    /**
     * @return array{
     *   decision: AuthenticationDecision,
     *   public_allow: bool,
     *   session_ok: bool,
     *   wordpress_candidate: bool
     * }
     */
    public function evaluate(PolicySnapshot $policy, RequestContext $context): array
    {
        $decision = $this->manager->evaluate(
            $policy->authentication,
            $context,
            new AuthenticationEvaluationContext(
                $policy->id->id,
                $policy->authorization->isAllowAll(),
            ),
        );

        return [
            'decision' => $decision,
            'public_allow' => $decision->publicAllow,
            'session_ok' => $decision->sessionUsed,
            'wordpress_candidate' => $decision->wordpressCandidate,
        ];
    }
}
