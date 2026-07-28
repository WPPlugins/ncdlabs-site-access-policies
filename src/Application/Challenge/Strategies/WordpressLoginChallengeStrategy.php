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

final class WordpressLoginChallengeStrategy implements ChallengeStrategy
{
    public function id(): ChallengeStrategyId
    {
        return ChallengeStrategyId::WordpressLogin;
    }

    public function supports(ChallengeSelectionContext $context): bool
    {
        return $context->intendedOutcome === DecisionOutcome::ChallengeRequired
            && count($context->methods) === 1
            && $context->methods[0] === AuthenticationMethodId::WordpressLogin;
    }

    public function select(ChallengeSelectionContext $context): ChallengeDecision
    {
        return new ChallengeDecision(
            ChallengeType::WordpressLogin,
            true,
            DecisionReasonCode::AuthenticationRequired,
            ChallengePresentationType::RedirectLogin,
            ChallengeStrategyId::WordpressLogin,
            ChallengeReasonCode::WordpressLoginChallengeSelected,
            $context->methods,
            true,
            true,
            401,
            true,
            true,
            'challenge_wordpress_login',
            '',
            [],
            ChallengeDecision::assertSafeDiagnostics([
                'path' => 'wordpress_login',
                'presentation' => 'html_with_login_link',
                'policy_id' => $context->policyId,
            ]),
        );
    }
}
