<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Authentication;

enum AuthenticationLogic: string
{
    case Any = 'any';
    case All = 'all';

    public static function fromPersisted(string $value): self
    {
        // Legacy "one" normalized to any (matches ChallengeRenderer).
        if ($value === 'one' || $value === '') {
            return self::Any;
        }

        return self::tryFrom($value) ?? self::Any;
    }
}
