<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Support;

/**
 * Email address parsing helpers shared across request context, simulation, and Premium authz.
 */
final class EmailAddress
{
    public static function normalize(string $email): string
    {
        return strtolower(trim($email));
    }

    public static function domain(string $email): string
    {
        $email = self::normalize($email);
        $at = strrpos($email, '@');
        if ($at === false) {
            return '';
        }

        return substr($email, $at + 1);
    }

    public static function normalizeDomain(string $domain): string
    {
        return strtolower(ltrim(trim($domain), '@'));
    }
}
