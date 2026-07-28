<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Challenge;

use WPAccessPolicyManager\Domain\Decision\ChallengeDecision;
use WPAccessPolicyManager\Domain\Policy\PolicySnapshot;
use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Port used by PolicyEvaluator. Production binds ChallengeManagerSelectionAdapter.
 */
interface ChallengeSelectionPort
{
    public function selectChallenge(PolicySnapshot $policy, RequestContext $context): ChallengeDecision;
}
