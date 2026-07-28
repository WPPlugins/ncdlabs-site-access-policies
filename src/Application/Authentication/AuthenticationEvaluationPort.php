<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Authentication;

use WPAccessPolicyManager\Domain\Decision\AuthenticationDecision;
use WPAccessPolicyManager\Domain\Policy\PolicySnapshot;
use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Port used by PolicyEvaluator. Production binds AuthenticationManagerEvaluationAdapter.
 *
 * @return array{
 *   decision: AuthenticationDecision,
 *   public_allow: bool,
 *   session_ok: bool,
 *   wordpress_candidate: bool
 * }
 */
interface AuthenticationEvaluationPort
{
    /**
     * @return array{
     *   decision: AuthenticationDecision,
     *   public_allow: bool,
     *   session_ok: bool,
     *   wordpress_candidate: bool
     * }
     */
    public function evaluate(PolicySnapshot $policy, RequestContext $context): array;
}
