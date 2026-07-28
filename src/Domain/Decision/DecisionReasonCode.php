<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Decision;

/**
 * Stable machine-readable reason codes. Human copy is a presentation concern.
 */
enum DecisionReasonCode: string
{
    case PolicyMatched = 'policy_matched';
    case PolicyNotMatched = 'policy_not_matched';
    case DefaultPolicyAllow = 'default_policy_allow';
    case DefaultPolicyDeny = 'default_policy_deny';
    case AuthenticationRequired = 'authentication_required';
    case AuthenticationSatisfied = 'authentication_satisfied';
    case WordpressLoginRequired = 'wordpress_login_required';
    case PasswordRequired = 'password_required';
    case PasskeyRequired = 'passkey_required';
    case UserNotAuthorized = 'user_not_authorized';
    case RoleAuthorized = 'role_authorized';
    case CapabilityAuthorized = 'capability_authorized';
    case ExplicitlyDenied = 'explicitly_denied';
    case ObserveModeWouldDeny = 'observe_mode_would_deny';
    case ObserveModeWouldChallenge = 'observe_mode_would_challenge';
    case ObserveModeAllow = 'observe_mode_allow';
    case PublicAllow = 'public_allow';
    case SessionValid = 'session_valid';
    case InvalidPolicyConfiguration = 'invalid_policy_configuration';
}
