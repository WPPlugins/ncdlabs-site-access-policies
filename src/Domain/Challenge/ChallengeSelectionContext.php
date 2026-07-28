<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Challenge;

use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethodId;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationLogic;
use WPAccessPolicyManager\Domain\Decision\AuthenticationDecision;
use WPAccessPolicyManager\Domain\Decision\AuthorizationDecision;
use WPAccessPolicyManager\Domain\Decision\DecisionOutcome;
use WPAccessPolicyManager\Domain\Policy\PolicySnapshot;
use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Immutable input for challenge strategy selection.
 *
 * @param list<AuthenticationMethodId> $methods
 * @param list<string> $satisfiedMethodValues
 */
final readonly class ChallengeSelectionContext
{
    /**
     * @param list<AuthenticationMethodId> $methods
     * @param list<string> $satisfiedMethodValues
     */
    public function __construct(
        public DecisionOutcome $intendedOutcome,
        public array $methods,
        public AuthenticationLogic $authLogic,
        public ?int $policyId,
        public RequestContext $request,
        public ?AuthenticationDecision $authentication = null,
        public ?AuthorizationDecision $authorization = null,
        public array $satisfiedMethodValues = [],
        public bool $observeMode = false,
    ) {
    }

    public static function forPolicyChallenge(
        PolicySnapshot $policy,
        RequestContext $context,
        ?AuthenticationDecision $authentication = null,
    ): self {
        return new self(
            DecisionOutcome::ChallengeRequired,
            $policy->authentication->methods,
            $policy->authentication->logic,
            $policy->id->id,
            $context,
            $authentication,
            null,
            $context->authentication->satisfiedMethods,
            $context->globalObserve || $policy->observeOnly,
        );
    }

    public function requiresAll(): bool
    {
        return $this->authLogic === AuthenticationLogic::All && $this->methods !== [];
    }
}
