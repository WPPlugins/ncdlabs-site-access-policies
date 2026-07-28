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

/**
 * Uses capabilities already resolved onto AuthorizationIdentity / RequestContext.
 * Does not call current_user_can().
 */
final class CapabilitiesAuthorizationRule implements AuthorizationRule
{
    public function id(): AuthorizationRuleId
    {
        return AuthorizationRuleId::Capabilities;
    }

    public function supports(AuthorizationRuleRequirement $requirement): bool
    {
        return $requirement->ruleId === AuthorizationRuleId::Capabilities;
    }

    public function evaluate(
        AuthorizationRuleRequirement $requirement,
        AuthorizationIdentity $identity,
        AuthenticationDecision $authentication,
        RequestContext $context,
    ): AuthorizationRuleResult {
        $required = array_values(array_filter(array_map(
            static fn ($c): string => (string) $c,
            (array) ($requirement->params['capabilities'] ?? []),
        ), static fn (string $c): bool => $c !== ''));

        if (! $identity->isNamedUser() || $required === []) {
            return AuthorizationRuleResult::noMatch(
                AuthorizationRuleId::Capabilities,
                $identity->isNamedUser()
                    ? AuthorizationReasonCode::CapabilityNotAllowed
                    : AuthorizationReasonCode::WordpressIdentityRequired,
                [
                    'identity_type' => $identity->type,
                    'configured_capabilities' => $required,
                ],
            );
        }

        $have = $identity->capabilities;
        $matched = [];
        foreach ($required as $cap) {
            if (in_array($cap, $have, true)) {
                $matched[] = $cap;
            }
        }

        if ($matched !== []) {
            return AuthorizationRuleResult::allowed(
                AuthorizationRuleId::Capabilities,
                AuthorizationReasonCode::CapabilityAllowed,
                [
                    'user_id' => $identity->wordpressUserId,
                    'configured_capabilities' => $required,
                    'matched_capabilities' => $matched,
                ],
            );
        }

        return AuthorizationRuleResult::noMatch(
            AuthorizationRuleId::Capabilities,
            AuthorizationReasonCode::CapabilityNotAllowed,
            [
                'user_id' => $identity->wordpressUserId,
                'configured_capabilities' => $required,
            ],
        );
    }
}
