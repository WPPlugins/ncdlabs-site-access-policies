<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Database;

/**
 * Thin wrapper around WordPress dbDelta() for Create* schema migrations.
 *
 * Loads wp-admin/includes/upgrade.php only when dbDelta is not already defined,
 * then calls dbDelta() immediately — the documented exception for this core file
 * (see Creating Tables with Plugins).
 */
final class DbDelta
{
    /**
     * @return array<string, string> Messages from dbDelta (table created/updated notices).
     */
    public static function run(string $sql): array
    {
        if (! function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        return dbDelta($sql);
    }
}
