<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Challenge;

use WPAccessPolicyManager\Domain\Decision\ChallengeDecision;

/**
 * Selects one challenge presentation intent. Side-effect free; no HTML/headers/cookies.
 */
interface ChallengeStrategy
{
    public function id(): ChallengeStrategyId;

    public function supports(ChallengeSelectionContext $context): bool;

    public function select(ChallengeSelectionContext $context): ChallengeDecision;
}
