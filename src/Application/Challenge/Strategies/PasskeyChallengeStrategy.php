<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Challenge\Strategies;

use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethodId;
use WPAccessPolicyManager\Domain\Challenge\ChallengePresentationType;
use WPAccessPolicyManager\Domain\Challenge\ChallengeReasonCode;
use WPAccessPolicyManager\Domain\Challenge\ChallengeSelectionContext;
use WPAccessPolicyManager\Domain\Challenge\ChallengeStrategy;
use WPAccessPolicyManager\Domain\Challenge\ChallengeStrategyId;
use WPAccessPolicyManager\Domain\Decision\ChallengeDecision;
use WPAccessPolicyManager\Domain\Decision\ChallengeType;
use WPAccessPolicyManager\Domain\Decision\DecisionOutcome;
use WPAccessPolicyManager\Domain\Decision\DecisionReasonCode;

final class PasskeyChallengeStrategy implements ChallengeStrategy
{
    public function id(): ChallengeStrategyId
    {
        return ChallengeStrategyId::Passkey;
    }

    public function supports(ChallengeSelectionContext $context): bool
    {
        return $context->intendedOutcome === DecisionOutcome::ChallengeRequired
            && count($context->methods) === 1
            && $context->methods[0] === AuthenticationMethodId::Passkey;
    }

    public function select(ChallengeSelectionContext $context): ChallengeDecision
    {
        return new ChallengeDecision(
            ChallengeType::Passkey,
            true,
            DecisionReasonCode::AuthenticationRequired,
            ChallengePresentationType::HtmlChallenge,
            ChallengeStrategyId::Passkey,
            ChallengeReasonCode::PasskeyChallengeSelected,
            $context->methods,
            true,
            true,
            401,
            true,
            true,
            'challenge_passkey',
            '',
            [],
            ChallengeDecision::assertSafeDiagnostics([
                'path' => 'passkey',
                'requires_https' => true,
                'auth_logic' => $context->authLogic->value,
                'policy_id' => $context->policyId,
            ]),
        );
    }
}
