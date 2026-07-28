<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Authorization\Rules;

use WPAccessPolicyManager\Application\Authorization\EmailDomainAuthorizationResolver;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationIdentity;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationReasonCode;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRule;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRuleId;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRuleRequirement;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRuleResult;
use WPAccessPolicyManager\Domain\Decision\AuthenticationDecision;
use WPAccessPolicyManager\Domain\Request\RequestContext;

final class EmailDomainAuthorizationRule implements AuthorizationRule
{
    public function __construct(
        private readonly ?EmailDomainAuthorizationResolver $resolver = null,
    ) {
    }

    public function id(): AuthorizationRuleId
    {
        return AuthorizationRuleId::EmailDomain;
    }

    public function supports(AuthorizationRuleRequirement $requirement): bool
    {
        return $requirement->ruleId === AuthorizationRuleId::EmailDomain;
    }

    public function evaluate(
        AuthorizationRuleRequirement $requirement,
        AuthorizationIdentity $identity,
        AuthenticationDecision $authentication,
        RequestContext $context,
    ): AuthorizationRuleResult {
        if (! $identity->isNamedUser() || $identity->email === '') {
            return AuthorizationRuleResult::noMatch(
                AuthorizationRuleId::EmailDomain,
                AuthorizationReasonCode::EmailDomainNotAllowed,
                ['identity_type' => $identity->type],
            );
        }

        if ($this->resolver === null) {
            return AuthorizationRuleResult::noMatch(
                AuthorizationRuleId::EmailDomain,
                AuthorizationReasonCode::AuthorizationRuleUnsupported,
                [
                    'user_id' => $identity->wordpressUserId,
                    'email_domain' => $identity->emailDomain,
                    'reason' => 'resolver_unavailable_fail_closed',
                ],
            );
        }

        if ($this->resolver->domainAllowed($identity->email)) {
            return AuthorizationRuleResult::allowed(
                AuthorizationRuleId::EmailDomain,
                AuthorizationReasonCode::EmailDomainAllowed,
                [
                    'user_id' => $identity->wordpressUserId,
                    'email_domain' => $identity->emailDomain,
                ],
            );
        }

        return AuthorizationRuleResult::noMatch(
            AuthorizationRuleId::EmailDomain,
            AuthorizationReasonCode::EmailDomainNotAllowed,
            [
                'user_id' => $identity->wordpressUserId,
                'email_domain' => $identity->emailDomain,
            ],
        );
    }
}
