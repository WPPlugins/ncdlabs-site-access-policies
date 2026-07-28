<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Policy;

/**
 * Persisted / evaluation status. Unknown stored values map via tryFromPersisted().
 */
enum PolicyStatus: string
{
    case Draft = 'draft';
    case Enabled = 'enabled';
    case Disabled = 'disabled';
    case Scheduled = 'scheduled';
    case Expired = 'expired';
    case ObserveOnly = 'observe-only';

    public static function tryFromPersisted(string $value): ?self
    {
        return self::tryFrom($value);
    }
}
