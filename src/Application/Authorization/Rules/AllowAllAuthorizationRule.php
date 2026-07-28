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

/** Anyone who completed authentication (allow_all pred). */
final class AllowAllAuthorizationRule implements AuthorizationRule
{
    public function id(): AuthorizationRuleId
    {
        return AuthorizationRuleId::AllowAll;
    }

    public function supports(AuthorizationRuleRequirement $requirement): bool
    {
        return $requirement->ruleId === AuthorizationRuleId::AllowAll;
    }

    public function evaluate(
        AuthorizationRuleRequirement $requirement,
        AuthorizationIdentity $identity,
        AuthenticationDecision $authentication,
        RequestContext $context,
    ): AuthorizationRuleResult {
        // allow_all does not require named identity — credential possession or prior authn is enough.
        // Passive engine still only reaches authz after authentication phase allows candidate/session/REST verify.
        if ($identity->isAnonymous() && ! $authentication->satisfied && ! $authentication->sessionUsed && ! $authentication->publicAllow) {
            // Still "matches" allow_all semantically; orchestration decides whether authz runs.
            return AuthorizationRuleResult::allowed(
                AuthorizationRuleId::AllowAll,
                AuthorizationReasonCode::AllowAllMatched,
                ['identity_type' => $identity->type, 'note' => 'allow_all_pred'],
            );
        }

        return AuthorizationRuleResult::allowed(
            AuthorizationRuleId::AllowAll,
            AuthorizationReasonCode::AllowAllMatched,
            [
                'identity_type' => $identity->type,
                'credential_possession' => $identity->isCredentialPossessionOnly(),
            ],
        );
    }
}
