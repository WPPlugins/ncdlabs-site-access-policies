<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Authorization;

use WPAccessPolicyManager\Application\Authorization\Rules\AccessGroupsAuthorizationRule;
use WPAccessPolicyManager\Application\Authorization\Rules\AllowAllAuthorizationRule;
use WPAccessPolicyManager\Application\Authorization\Rules\AnyLoggedInAuthorizationRule;
use WPAccessPolicyManager\Application\Authorization\Rules\CapabilitiesAuthorizationRule;
use WPAccessPolicyManager\Application\Authorization\Rules\EmailDomainAuthorizationRule;
use WPAccessPolicyManager\Application\Authorization\Rules\ExplicitAllowAuthorizationRule;
use WPAccessPolicyManager\Application\Authorization\Rules\ExplicitDenyAuthorizationRule;
use WPAccessPolicyManager\Application\Authorization\Rules\PasskeyHolderAuthorizationRule;
use WPAccessPolicyManager\Application\Authorization\Rules\PasswordHolderAuthorizationRule;
use WPAccessPolicyManager\Application\Authorization\Rules\RolesAuthorizationRule;
use WPAccessPolicyManager\Application\Authorization\Rules\SelectedUsersAuthorizationRule;

/** Builds the production AuthorizationRuleRegistry. */
final class BuiltInAuthorizationRuleFactory
{
    public function create(
        ?AccessGroupMembershipResolver $groups = null,
        ?EmailDomainAuthorizationResolver $emails = null,
    ): AuthorizationRuleRegistry {
        return new AuthorizationRuleRegistry([
            new AllowAllAuthorizationRule(),
            new AnyLoggedInAuthorizationRule(),
            new SelectedUsersAuthorizationRule(),
            new RolesAuthorizationRule(),
            new CapabilitiesAuthorizationRule(),
            new ExplicitDenyAuthorizationRule(),
            new ExplicitAllowAuthorizationRule(),
            new PasswordHolderAuthorizationRule(),
            new PasskeyHolderAuthorizationRule(),
            new AccessGroupsAuthorizationRule($groups),
            new EmailDomainAuthorizationRule($emails),
        ]);
    }
}
