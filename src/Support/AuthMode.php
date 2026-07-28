<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Support;

/**
 * Shared helpers for completing authenticated sessions under auth_mode rules.
 * (Kept thin — logic lives primarily in RestRegistrar + AuthModeTracker.)
 */
final class AuthMode
{
    public static function normalize(string $mode): string
    {
        $mode = strtolower(trim($mode));
        if ($mode === 'one') {
            return 'any';
        }

        return in_array($mode, ['any', 'all'], true) ? $mode : 'any';
    }
}
