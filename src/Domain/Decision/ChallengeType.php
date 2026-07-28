<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Decision;

enum ChallengeType: string
{
    case None = 'none';
    case Password = 'password';
    case Passkey = 'passkey';
    case WordpressLogin = 'wordpress_login';
    case MultiMethod = 'multi_method';
    case Denied = 'denied';
}
