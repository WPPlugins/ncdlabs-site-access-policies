<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Authentication;

/**
 * Machine-readable authentication reason codes.
 */
enum AuthenticationReasonCode: string
{
    case AuthenticationSatisfied = 'authentication_satisfied';
    case AuthenticationRequired = 'authentication_required';
    case AuthenticationPartial = 'authentication_partial';
    case AuthenticationMethodUnsupported = 'authentication_method_unsupported';
    case AuthenticationConfigurationInvalid = 'authentication_configuration_invalid';
    case AuthenticationNotRequired = 'authentication_not_required';
    case PasswordSessionValid = 'password_session_valid';
    case PasswordChallengeRequired = 'password_challenge_required';
    case PasskeySessionValid = 'passkey_session_valid';
    case PasskeyChallengeRequired = 'passkey_challenge_required';
    case WordpressUserAuthenticated = 'wordpress_user_authenticated';
    case WordpressLoginRequired = 'wordpress_login_required';
    case SessionValid = 'session_valid';
    case SessionExpired = 'session_expired';
    case AllMethodsSatisfied = 'all_methods_satisfied';
    case AnyMethodSatisfied = 'any_method_satisfied';
    case NoMethodSatisfied = 'no_method_satisfied';
    case UnknownMethod = 'unknown_method';
}
