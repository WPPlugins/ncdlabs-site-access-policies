<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Authorization;

/**
 * Legacy authz.mode mirror. Evaluation truth is AuthzTree; this preserves persisted meaning.
 */
enum AuthorizationMode: string
{
    case AllowAll = 'allow_all';
    case AnyLoggedIn = 'any_logged_in';
    case DefaultDeny = 'default_deny';

    public static function fromPersisted(string $value): self
    {
        return self::tryFrom($value) ?? self::DefaultDeny;
    }
}
