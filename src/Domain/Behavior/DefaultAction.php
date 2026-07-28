<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Behavior;

enum DefaultAction: string
{
    case Allow = 'allow';
    case Deny = 'deny';

    public static function fromPersisted(string $value): self
    {
        return self::tryFrom($value) ?? self::Allow;
    }
}
