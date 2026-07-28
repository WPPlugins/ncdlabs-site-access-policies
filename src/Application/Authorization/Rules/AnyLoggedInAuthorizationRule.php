<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Authorization\Rules;

use WPAccessPolicyManager\Domain\Authorization\AuthorizationIdentity;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationReasonCode;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRule;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRuleId;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRuleRequirement;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRuleResult;
use WPAccessPolicyManager\Domain\Decision\AuthenticationDecision;
use WPAccessPolicyManager\Domain\Request\RequestContext;

final class AnyLoggedInAuthorizationRule implements AuthorizationRule
{
    public function id(): AuthorizationRuleId
    {
        return AuthorizationRuleId::AnyLoggedIn;
    }

    public function supports(AuthorizationRuleRequirement $requirement): bool
    {
        return $requirement->ruleId === AuthorizationRuleId::AnyLoggedIn;
    }

    public function evaluate(
        AuthorizationRuleRequirement $requirement,
        AuthorizationIdentity $identity,
        AuthenticationDecision $authentication,
        RequestContext $context,
    ): AuthorizationRuleResult {
        if ($identity->isNamedUser()) {
            return AuthorizationRuleResult::allowed(
                AuthorizationRuleId::AnyLoggedIn,
                AuthorizationReasonCode::AnyLoggedInAllowed,
                [
                    'user_id' => $identity->wordpressUserId,
                    'identity_type' => $identity->type,
                ],
            );
        }

        return AuthorizationRuleResult::noMatch(
            AuthorizationRuleId::AnyLoggedIn,
            AuthorizationReasonCode::WordpressIdentityRequired,
            [
                'identity_type' => $identity->type,
                'credential_possession' => $identity->isCredentialPossessionOnly(),
            ],
        );
    }
}
