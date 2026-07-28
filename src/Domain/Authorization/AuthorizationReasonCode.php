<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Authorization;

/**
 * Machine-readable authorization reason codes.
 */
enum AuthorizationReasonCode: string
{
    case AuthorizationAllowed = 'authorization_allowed';
    case AuthorizationDenied = 'authorization_denied';
    case ExplicitDenyMatched = 'explicit_deny_matched';
    case ExplicitDenyUserRecord = 'explicit_deny_user_record';
    case ExplicitAllowMatched = 'explicit_allow_matched';
    case UserAllowed = 'user_allowed';
    case UserNotAllowed = 'user_not_allowed';
    case RoleAllowed = 'role_allowed';
    case RoleNotAllowed = 'role_not_allowed';
    case CapabilityAllowed = 'capability_allowed';
    case CapabilityNotAllowed = 'capability_not_allowed';
    case AccessGroupAllowed = 'access_group_allowed';
    case AccessGroupNotAllowed = 'access_group_not_allowed';
    case EmailDomainAllowed = 'email_domain_allowed';
    case EmailDomainNotAllowed = 'email_domain_not_allowed';
    case AnyLoggedInAllowed = 'any_logged_in_allowed';
    case WordpressIdentityRequired = 'wordpress_identity_required';
    case CredentialOnlyAllowed = 'credential_only_allowed';
    case AllowAllMatched = 'allow_all_matched';
    case PasswordHolderAllowed = 'password_holder_allowed';
    case PasskeyHolderAllowed = 'passkey_holder_allowed';
    case AuthorizedUserRecordAllowed = 'authorized_user_record_allowed';
    case TreeAllowed = 'tree_allow';
    case TreeDenied = 'tree_deny';
    case DefaultDenyApplied = 'default_deny_applied';
    case AuthorizationConfigurationInvalid = 'authorization_configuration_invalid';
    case AuthorizationRuleUnsupported = 'authorization_rule_unsupported';
    case AuthorizationUnavailable = 'authorization_unavailable';
    case NotApplicable = 'authorization_not_applicable';
}
