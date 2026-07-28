<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Authorization\Rules;

use WPAccessPolicyManager\Application\Authorization\AccessGroupMembershipResolver;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationIdentity;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationReasonCode;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRule;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRuleId;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRuleRequirement;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRuleResult;
use WPAccessPolicyManager\Domain\Decision\AuthenticationDecision;
use WPAccessPolicyManager\Domain\Request\RequestContext;

final class AccessGroupsAuthorizationRule implements AuthorizationRule
{
    public function __construct(
        private readonly ?AccessGroupMembershipResolver $resolver = null,
    ) {
    }

    public function id(): AuthorizationRuleId
    {
        return AuthorizationRuleId::AccessGroups;
    }

    public function supports(AuthorizationRuleRequirement $requirement): bool
    {
        return $requirement->ruleId === AuthorizationRuleId::AccessGroups;
    }

    public function evaluate(
        AuthorizationRuleRequirement $requirement,
        AuthorizationIdentity $identity,
        AuthenticationDecision $authentication,
        RequestContext $context,
    ): AuthorizationRuleResult {
        $groupIds = array_values(array_filter(array_map(
            static fn ($id): int => (int) $id,
            (array) ($requirement->params['ids'] ?? []),
        ), static fn (int $id): bool => $id > 0));

        if (! $identity->isNamedUser() || $groupIds === []) {
            return AuthorizationRuleResult::noMatch(
                AuthorizationRuleId::AccessGroups,
                AuthorizationReasonCode::AccessGroupNotAllowed,
                [
                    'identity_type' => $identity->type,
                    'configured_group_ids' => $groupIds,
                ],
            );
        }

        if ($this->resolver === null) {
            return AuthorizationRuleResult::noMatch(
                AuthorizationRuleId::AccessGroups,
                AuthorizationReasonCode::AuthorizationRuleUnsupported,
                [
                    'user_id' => $identity->wordpressUserId,
                    'configured_group_ids' => $groupIds,
                    'reason' => 'resolver_unavailable_fail_closed',
                ],
            );
        }

        $userId = (int) $identity->wordpressUserId;
        if ($this->resolver->userInGroups($userId, $groupIds)) {
            return AuthorizationRuleResult::allowed(
                AuthorizationRuleId::AccessGroups,
                AuthorizationReasonCode::AccessGroupAllowed,
                [
                    'user_id' => $userId,
                    'configured_group_ids' => $groupIds,
                ],
            );
        }

        return AuthorizationRuleResult::noMatch(
            AuthorizationRuleId::AccessGroups,
            AuthorizationReasonCode::AccessGroupNotAllowed,
            [
                'user_id' => $userId,
                'configured_group_ids' => $groupIds,
            ],
        );
    }
}
