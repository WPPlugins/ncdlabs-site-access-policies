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

final class SelectedUsersAuthorizationRule implements AuthorizationRule
{
    public function id(): AuthorizationRuleId
    {
        return AuthorizationRuleId::SelectedUsers;
    }

    public function supports(AuthorizationRuleRequirement $requirement): bool
    {
        return $requirement->ruleId === AuthorizationRuleId::SelectedUsers;
    }

    public function evaluate(
        AuthorizationRuleRequirement $requirement,
        AuthorizationIdentity $identity,
        AuthenticationDecision $authentication,
        RequestContext $context,
    ): AuthorizationRuleResult {
        $ids = array_values(array_unique(array_map(
            static fn ($v): int => (int) $v,
            (array) ($requirement->params['ids'] ?? []),
        )));
        $ids = array_values(array_filter($ids, static fn (int $id): bool => $id > 0));

        if (! $identity->isNamedUser()) {
            return AuthorizationRuleResult::noMatch(
                AuthorizationRuleId::SelectedUsers,
                AuthorizationReasonCode::WordpressIdentityRequired,
                ['identity_type' => $identity->type, 'configured_count' => count($ids)],
            );
        }

        $userId = (int) $identity->wordpressUserId;
        if (in_array($userId, $ids, true)) {
            return AuthorizationRuleResult::allowed(
                AuthorizationRuleId::SelectedUsers,
                AuthorizationReasonCode::UserAllowed,
                ['user_id' => $userId, 'configured_count' => count($ids)],
            );
        }

        return AuthorizationRuleResult::noMatch(
            AuthorizationRuleId::SelectedUsers,
            AuthorizationReasonCode::UserNotAllowed,
            ['user_id' => $userId, 'configured_count' => count($ids)],
        );
    }
}
