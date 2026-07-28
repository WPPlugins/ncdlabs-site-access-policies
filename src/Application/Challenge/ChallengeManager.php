<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Challenge;

use WPAccessPolicyManager\Domain\Decision\AccessDecision;
use WPAccessPolicyManager\Domain\Decision\ChallengeDecision;
use WPAccessPolicyManager\Domain\Policy\PolicySnapshot;
use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Centralized challenge selection (no rendering, redirects, or cookies).
 */
interface ChallengeManager
{
    public function selectChallenge(
        AccessDecision $decision,
        RequestContext $context,
    ): ChallengeDecision;

    /**
     * PolicyEvaluator path when outcome is already known to require a challenge.
     */
    public function selectForPolicy(
        PolicySnapshot $policy,
        RequestContext $context,
    ): ChallengeDecision;
}
