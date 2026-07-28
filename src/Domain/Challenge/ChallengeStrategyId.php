<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Challenge;

/**
 * Stable challenge strategy identifiers.
 */
enum ChallengeStrategyId: string
{
    case None = 'none';
    case Password = 'password';
    case Passkey = 'passkey';
    case WordpressLogin = 'wordpress_login';
    case MultiMethod = 'multi_method';
    case Denied = 'denied';
    case Recovery = 'recovery';
}
