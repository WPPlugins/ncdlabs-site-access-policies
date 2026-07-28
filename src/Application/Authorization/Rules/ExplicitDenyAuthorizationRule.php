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

final class ExplicitDenyAuthorizationRule implements AuthorizationRule
{
    public function id(): AuthorizationRuleId
    {
        return AuthorizationRuleId::ExplicitDeny;
    }

    public function supports(AuthorizationRuleRequirement $requirement): bool
    {
        return $requirement->ruleId === AuthorizationRuleId::ExplicitDeny
            || $requirement->ruleId === AuthorizationRuleId::ExplicitDenyUserRecord;
    }

    public function evaluate(
        AuthorizationRuleRequirement $requirement,
        AuthorizationIdentity $identity,
        AuthenticationDecision $authentication,
        RequestContext $context,
    ): AuthorizationRuleResult {
        if (! $identity->isNamedUser()) {
            return AuthorizationRuleResult::noMatch(
                $requirement->ruleId,
                AuthorizationReasonCode::WordpressIdentityRequired,
                ['identity_type' => $identity->type],
            );
        }

        $userId = (int) $identity->wordpressUserId;
        $denyIds = array_map('intval', (array) ($requirement->params['ids'] ?? []));

        if (in_array($userId, $denyIds, true)) {
            return AuthorizationRuleResult::denied(
                AuthorizationRuleId::ExplicitDeny,
                AuthorizationReasonCode::ExplicitDenyMatched,
                ['user_id' => $userId],
            );
        }

        if (! empty($requirement->params['user_record_denied'])) {
            return AuthorizationRuleResult::denied(
                AuthorizationRuleId::ExplicitDenyUserRecord,
                AuthorizationReasonCode::ExplicitDenyUserRecord,
                ['user_id' => $userId],
            );
        }

        return AuthorizationRuleResult::noMatch(
            $requirement->ruleId,
            AuthorizationReasonCode::UserNotAllowed,
            ['user_id' => $userId],
        );
    }
}
