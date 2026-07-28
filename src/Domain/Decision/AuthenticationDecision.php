<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Decision;

use WPAccessPolicyManager\Domain\Authentication\AuthenticatedIdentity;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationDecisionStatus;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationLogic;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethodId;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethodResult;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationReasonCode;

/**
 * Structured authentication evaluation result.
 *
 * @param list<AuthenticationMethodId> $requiredMethods
 * @param list<AuthenticationMethodId> $satisfiedMethods
 * @param list<AuthenticationMethodId> $unsatisfiedMethods
 * @param list<AuthenticationMethodResult> $methodResults
 * @param array<string, mixed> $diagnostics
 * @param list<string> $warnings
 */
final readonly class AuthenticationDecision
{
    /**
     * @param list<AuthenticationMethodId> $requiredMethods
     * @param list<AuthenticationMethodId> $satisfiedMethods
     * @param list<AuthenticationMethodId> $unsatisfiedMethods
     * @param list<AuthenticationMethodResult> $methodResults
     * @param array<string, mixed> $diagnostics
     * @param list<string> $warnings
     */
    public function __construct(
        public AuthenticationDecisionStatus $status,
        public bool $required,
        public bool $satisfied,
        public AuthenticationLogic $logic,
        public array $requiredMethods,
        public array $satisfiedMethods,
        public array $unsatisfiedMethods,
        public array $methodResults,
        public bool $sessionUsed,
        public bool $challengeRequired,
        public bool $wordpressCandidate,
        public bool $publicAllow,
        public DecisionReasonCode $reasonCode,
        public AuthenticationReasonCode $authenticationReasonCode,
        public ?AuthenticatedIdentity $identity = null,
        public array $diagnostics = [],
        public array $warnings = [],
    ) {
    }

    public static function notRequired(): self
    {
        return new self(
            AuthenticationDecisionStatus::NotRequired,
            false,
            true,
            AuthenticationLogic::Any,
            [],
            [],
            [],
            [],
            false,
            false,
            false,
            true,
            DecisionReasonCode::PublicAllow,
            AuthenticationReasonCode::AuthenticationNotRequired,
            null,
            ['path' => 'not_required'],
        );
    }

    /**
     * Backward-compatible simple constructor used by tests / bridges.
     *
     * @param list<AuthenticationMethodId> $requiredMethods
     * @param list<AuthenticationMethodId> $satisfiedMethods
     */
    public static function simple(
        bool $required,
        bool $satisfied,
        array $requiredMethods,
        array $satisfiedMethods,
        DecisionReasonCode $reasonCode,
    ): self {
        $status = match (true) {
            ! $required && $satisfied => AuthenticationDecisionStatus::NotRequired,
            $satisfied => AuthenticationDecisionStatus::Satisfied,
            $reasonCode === DecisionReasonCode::AuthenticationRequired => AuthenticationDecisionStatus::ChallengeRequired,
            default => AuthenticationDecisionStatus::Unsatisfied,
        };

        return new self(
            $status,
            $required,
            $satisfied,
            AuthenticationLogic::Any,
            $requiredMethods,
            $satisfiedMethods,
            array_values(array_filter(
                $requiredMethods,
                static fn (AuthenticationMethodId $id): bool => ! in_array($id, $satisfiedMethods, true),
            )),
            [],
            $reasonCode === DecisionReasonCode::SessionValid,
            $status === AuthenticationDecisionStatus::ChallengeRequired,
            false,
            $status === AuthenticationDecisionStatus::NotRequired,
            $reasonCode,
            match ($reasonCode) {
                DecisionReasonCode::SessionValid => AuthenticationReasonCode::SessionValid,
                DecisionReasonCode::PublicAllow => AuthenticationReasonCode::AuthenticationNotRequired,
                DecisionReasonCode::AuthenticationSatisfied => AuthenticationReasonCode::AuthenticationSatisfied,
                default => AuthenticationReasonCode::AuthenticationRequired,
            },
        );
    }
}
