<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Challenge;

enum ChallengeReasonCode: string
{
    case ChallengeNotRequired = 'challenge_not_required';
    case AuthenticationChallengeRequired = 'authentication_challenge_required';
    case PasswordChallengeSelected = 'password_challenge_selected';
    case PasskeyChallengeSelected = 'passkey_challenge_selected';
    case WordpressLoginChallengeSelected = 'wordpress_login_challenge_selected';
    case MultiMethodChallengeSelected = 'multi_method_challenge_selected';
    case AccessDenied = 'access_denied_challenge';
    case RecoveryAvailable = 'recovery_available';
    case StrategyUnsupported = 'challenge_strategy_unsupported';
}
