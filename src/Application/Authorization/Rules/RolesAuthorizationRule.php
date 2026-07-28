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

final class RolesAuthorizationRule implements AuthorizationRule
{
    public function id(): AuthorizationRuleId
    {
        return AuthorizationRuleId::Roles;
    }

    public function supports(AuthorizationRuleRequirement $requirement): bool
    {
        return $requirement->ruleId === AuthorizationRuleId::Roles;
    }

    public function evaluate(
        AuthorizationRuleRequirement $requirement,
        AuthorizationIdentity $identity,
        AuthenticationDecision $authentication,
        RequestContext $context,
    ): AuthorizationRuleResult {
        $required = array_values(array_filter(array_map(
            static fn ($r): string => strtolower(trim((string) $r)),
            (array) ($requirement->params['roles'] ?? []),
        ), static fn (string $r): bool => $r !== ''));

        if (! $identity->isNamedUser() || $required === []) {
            return AuthorizationRuleResult::noMatch(
                AuthorizationRuleId::Roles,
                $identity->isNamedUser()
                    ? AuthorizationReasonCode::RoleNotAllowed
                    : AuthorizationReasonCode::WordpressIdentityRequired,
                [
                    'identity_type' => $identity->type,
                    'configured_roles' => $required,
                ],
            );
        }

        $have = array_map(static fn (string $r): string => strtolower($r), $identity->roles);
        $matched = array_values(array_intersect($required, $have));
        if ($matched !== []) {
            return AuthorizationRuleResult::allowed(
                AuthorizationRuleId::Roles,
                AuthorizationReasonCode::RoleAllowed,
                [
                    'user_id' => $identity->wordpressUserId,
                    'configured_roles' => $required,
                    'matched_roles' => $matched,
                ],
            );
        }

        return AuthorizationRuleResult::noMatch(
            AuthorizationRuleId::Roles,
            AuthorizationReasonCode::RoleNotAllowed,
            [
                'user_id' => $identity->wordpressUserId,
                'configured_roles' => $required,
            ],
        );
    }
}
