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

final class PasskeyHolderAuthorizationRule implements AuthorizationRule
{
    public function id(): AuthorizationRuleId
    {
        return AuthorizationRuleId::PasskeyHolder;
    }

    public function supports(AuthorizationRuleRequirement $requirement): bool
    {
        return $requirement->ruleId === AuthorizationRuleId::PasskeyHolder;
    }

    public function evaluate(
        AuthorizationRuleRequirement $requirement,
        AuthorizationIdentity $identity,
        AuthenticationDecision $authentication,
        RequestContext $context,
    ): AuthorizationRuleResult {
        if ($identity->passkeyOk) {
            return AuthorizationRuleResult::allowed(
                AuthorizationRuleId::PasskeyHolder,
                AuthorizationReasonCode::PasskeyHolderAllowed,
                ['identity_type' => $identity->type],
            );
        }

        return AuthorizationRuleResult::noMatch(
            AuthorizationRuleId::PasskeyHolder,
            AuthorizationReasonCode::CredentialOnlyAllowed,
            ['identity_type' => $identity->type, 'passkey_ok' => false],
        );
    }
}
