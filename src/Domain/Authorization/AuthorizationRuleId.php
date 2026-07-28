<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Authorization;

/**
 * Stable authorization rule / predicate identifiers matching AuthzTree + deny/allow lists.
 */
enum AuthorizationRuleId: string
{
    case AllowAll = 'allow_all';
    case AnyLoggedIn = 'any_logged_in';
    case SelectedUsers = 'user_ids';
    case Roles = 'roles';
    case Capabilities = 'capabilities';
    case AccessGroups = 'access_group_ids';
    case EmailDomain = 'email_domain';
    case PasswordHolder = 'password_holder';
    case PasskeyHolder = 'passkey_holder';
    case AuthorizedUserRecord = 'authorized_user_record';
    case ExplicitDeny = 'explicit_deny';
    case ExplicitDenyUserRecord = 'explicit_deny_user_record';
    case ExplicitAllow = 'explicit_allow';
    case AuthzTree = 'authz_tree';
    case DefaultDeny = 'default_deny';

    public static function tryFromPersisted(string $value): ?self
    {
        return self::tryFrom($value);
    }
}
