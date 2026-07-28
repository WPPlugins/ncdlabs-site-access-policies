<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Challenge\Strategies;

use WPAccessPolicyManager\Domain\Challenge\ChallengePresentationType;
use WPAccessPolicyManager\Domain\Challenge\ChallengeReasonCode;
use WPAccessPolicyManager\Domain\Challenge\ChallengeSelectionContext;
use WPAccessPolicyManager\Domain\Challenge\ChallengeStrategy;
use WPAccessPolicyManager\Domain\Challenge\ChallengeStrategyId;
use WPAccessPolicyManager\Domain\Decision\ChallengeDecision;
use WPAccessPolicyManager\Domain\Decision\ChallengeType;
use WPAccessPolicyManager\Domain\Decision\DecisionOutcome;
use WPAccessPolicyManager\Domain\Decision\DecisionReasonCode;

final class DeniedChallengeStrategy implements ChallengeStrategy
{
    public function id(): ChallengeStrategyId
    {
        return ChallengeStrategyId::Denied;
    }

    public function supports(ChallengeSelectionContext $context): bool
    {
        return $context->intendedOutcome === DecisionOutcome::Deny;
    }

    public function select(ChallengeSelectionContext $context): ChallengeDecision
    {
        return ChallengeDecision::denied(DecisionReasonCode::DefaultPolicyDeny);
    }
}
