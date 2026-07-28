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

final class ExplicitAllowAuthorizationRule implements AuthorizationRule
{
    public function id(): AuthorizationRuleId
    {
        return AuthorizationRuleId::ExplicitAllow;
    }

    public function supports(AuthorizationRuleRequirement $requirement): bool
    {
        return $requirement->ruleId === AuthorizationRuleId::ExplicitAllow;
    }

    public function evaluate(
        AuthorizationRuleRequirement $requirement,
        AuthorizationIdentity $identity,
        AuthenticationDecision $authentication,
        RequestContext $context,
    ): AuthorizationRuleResult {
        if (! $identity->isNamedUser()) {
            return AuthorizationRuleResult::noMatch(
                AuthorizationRuleId::ExplicitAllow,
                AuthorizationReasonCode::WordpressIdentityRequired,
                ['identity_type' => $identity->type],
            );
        }

        $userId = (int) $identity->wordpressUserId;
        $allowIds = array_map('intval', (array) ($requirement->params['ids'] ?? []));
        if (in_array($userId, $allowIds, true)) {
            return AuthorizationRuleResult::allowed(
                AuthorizationRuleId::ExplicitAllow,
                AuthorizationReasonCode::ExplicitAllowMatched,
                ['user_id' => $userId],
            );
        }

        return AuthorizationRuleResult::noMatch(
            AuthorizationRuleId::ExplicitAllow,
            AuthorizationReasonCode::UserNotAllowed,
            ['user_id' => $userId],
        );
    }
}
