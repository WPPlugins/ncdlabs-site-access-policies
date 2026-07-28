<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Challenge;

use WPAccessPolicyManager\Domain\Decision\ChallengeDecision;
use WPAccessPolicyManager\Domain\Policy\PolicySnapshot;
use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Adapts ChallengeManager to ChallengeSelectionPort for PolicyEvaluator.
 */
final class ChallengeManagerSelectionAdapter implements ChallengeSelectionPort
{
    public function __construct(
        private readonly ChallengeManager $manager,
    ) {
    }

    public function selectChallenge(PolicySnapshot $policy, RequestContext $context): ChallengeDecision
    {
        return $this->manager->selectForPolicy($policy, $context);
    }
}
