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

/**
 * Catch-all for empty methods, multi-method, or single non-classic method IDs.
 * Matches historical MultiMethod challenge labeling.
 */
final class MultiMethodChallengeStrategy implements ChallengeStrategy
{
    public function id(): ChallengeStrategyId
    {
        return ChallengeStrategyId::MultiMethod;
    }

    public function supports(ChallengeSelectionContext $context): bool
    {
        if ($context->intendedOutcome !== DecisionOutcome::ChallengeRequired) {
            return false;
        }
        if (count($context->methods) !== 1) {
            return true;
        }
        $only = $context->methods[0];

        return ! in_array($only->value, ['password', 'passkey', 'wordpress_login'], true);
    }

    public function select(ChallengeSelectionContext $context): ChallengeDecision
    {
        return new ChallengeDecision(
            ChallengeType::MultiMethod,
            true,
            DecisionReasonCode::AuthenticationRequired,
            ChallengePresentationType::HtmlChallenge,
            ChallengeStrategyId::MultiMethod,
            ChallengeReasonCode::MultiMethodChallengeSelected,
            $context->methods,
            true,
            true,
            401,
            true,
            true,
            'challenge_multi',
            '',
            [],
            ChallengeDecision::assertSafeDiagnostics([
                'path' => 'multi_method',
                'configured_methods' => array_map(
                    static fn ($m): string => $m->value,
                    $context->methods,
                ),
                'satisfied_methods' => $context->satisfiedMethodValues,
                'requires_all' => $context->requiresAll(),
                'policy_id' => $context->policyId,
            ]),
        );
    }
}
