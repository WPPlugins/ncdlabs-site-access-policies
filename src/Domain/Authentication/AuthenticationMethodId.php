<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Authentication;

enum AuthenticationMethodId: string
{
    case Password = 'password';
    case Passkey = 'passkey';
    case WordpressLogin = 'wordpress_login';
    case VerifiedEmail = 'verified_email';
    case Email = 'email';
    case Idp = 'idp';
    case Recovery = 'recovery';

    public static function tryFromPersisted(string $value): ?self
    {
        return self::tryFrom($value);
    }
}
