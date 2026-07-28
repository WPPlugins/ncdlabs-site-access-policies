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

final class PasswordHolderAuthorizationRule implements AuthorizationRule
{
    public function id(): AuthorizationRuleId
    {
        return AuthorizationRuleId::PasswordHolder;
    }

    public function supports(AuthorizationRuleRequirement $requirement): bool
    {
        return $requirement->ruleId === AuthorizationRuleId::PasswordHolder;
    }

    public function evaluate(
        AuthorizationRuleRequirement $requirement,
        AuthorizationIdentity $identity,
        AuthenticationDecision $authentication,
        RequestContext $context,
    ): AuthorizationRuleResult {
        if ($identity->passwordOk) {
            return AuthorizationRuleResult::allowed(
                AuthorizationRuleId::PasswordHolder,
                AuthorizationReasonCode::PasswordHolderAllowed,
                ['identity_type' => $identity->type],
            );
        }

        return AuthorizationRuleResult::noMatch(
            AuthorizationRuleId::PasswordHolder,
            AuthorizationReasonCode::CredentialOnlyAllowed,
            ['identity_type' => $identity->type, 'password_ok' => false],
        );
    }
}
