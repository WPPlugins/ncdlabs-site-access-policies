<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Access;

use WPAccessPolicyManager\Domain\Decision\AccessDecision;
use WPAccessPolicyManager\Domain\Decision\AuthenticationDecision;
use WPAccessPolicyManager\Domain\Decision\AuthorizationResult;
use WPAccessPolicyManager\Domain\Decision\ChallengeDecision;
use WPAccessPolicyManager\Domain\Decision\ChallengeType;
use WPAccessPolicyManager\Domain\Decision\DecisionOutcome;
use WPAccessPolicyManager\Domain\Decision\DecisionReasonCode;
use WPAccessPolicyManager\Domain\Decision\PolicyMatchResult;
use WPAccessPolicyManager\Domain\Decision\PolicyMatchStatus;

/**
 * Convenience constructors for common AccessDecision shapes.
 */
final class AccessDecisionFactory
{
    private function __construct()
    {
    }

    public static function allow(
        DecisionReasonCode $reason,
        ?PolicyMatchResult $match = null,
        string $message = '',
    ): AccessDecision {
        $match ??= PolicyMatchResult::none();

        return new AccessDecision(
            DecisionOutcome::Allow,
            $match,
            $match->status !== PolicyMatchStatus::NotMatched,
            $match->isDefault,
            false,
            [],
            AuthenticationDecision::notRequired(),
            AuthorizationResult::allowAll(),
            ChallengeDecision::none(),
            false,
            $reason,
            $message,
            0,
            0,
            '',
            null,
        );
    }

    public static function deny(
        DecisionReasonCode $reason,
        PolicyMatchResult $match,
        string $message = '',
    ): AccessDecision {
        return new AccessDecision(
            DecisionOutcome::Deny,
            $match,
            true,
            $match->isDefault,
            false,
            [],
            AuthenticationDecision::notRequired(),
            new AuthorizationResult(false, $reason),
            ChallengeDecision::denied($reason),
            false,
            $reason,
            $message,
            0,
            0,
            '',
            null,
        );
    }

    public static function challenge(
        DecisionReasonCode $reason,
        PolicyMatchResult $match,
        ChallengeType $type = ChallengeType::MultiMethod,
        string $message = '',
    ): AccessDecision {
        return new AccessDecision(
            DecisionOutcome::ChallengeRequired,
            $match,
            true,
            false,
            true,
            [],
            AuthenticationDecision::simple(true, false, [], [], $reason),
            AuthorizationResult::allowAll(),
            new ChallengeDecision($type, true, $reason),
            false,
            $reason,
            $message,
            0,
            0,
            '',
            null,
        );
    }

    public static function observeAllow(
        DecisionReasonCode $reason,
        PolicyMatchResult $match,
        string $message = '',
    ): AccessDecision {
        return new AccessDecision(
            DecisionOutcome::ObserveOnlyAllow,
            $match,
            true,
            $match->isDefault,
            false,
            [],
            AuthenticationDecision::notRequired(),
            AuthorizationResult::allowAll(),
            ChallengeDecision::none(),
            true,
            $reason,
            $message,
            0,
            0,
            '',
            null,
        );
    }

    public static function configurationError(
        string $message,
        ?PolicyMatchResult $match = null,
    ): AccessDecision {
        $match ??= PolicyMatchResult::none();

        return new AccessDecision(
            DecisionOutcome::ConfigurationError,
            $match,
            $match->policyId !== null,
            $match->isDefault,
            false,
            [],
            AuthenticationDecision::notRequired(),
            new AuthorizationResult(false, DecisionReasonCode::InvalidPolicyConfiguration),
            ChallengeDecision::none(),
            false,
            DecisionReasonCode::InvalidPolicyConfiguration,
            $message,
            0,
            0,
            '',
            null,
        );
    }
}
