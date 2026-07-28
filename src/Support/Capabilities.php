<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Support;

final class Capabilities
{
    public const CAPS = [
        'manage_wpag',
        'manage_wpag_policies',
        'manage_wpag_access_groups',
        'manage_wpag_users',
        'manage_wpag_passwords',
        'manage_wpag_passkeys',
        'manage_wpag_sessions',
        'view_wpag_audit',
        'manage_wpag_notifications',
        'manage_wpag_appearance',
        'manage_wpag_settings',
        'manage_wpag_import_export',
        'manage_wpag_diagnostics',
    ];

    public static function register(): void
    {
        $role = get_role('administrator');
        if (! $role) {
            return;
        }

        foreach (self::CAPS as $cap) {
            $role->add_cap($cap);
        }
    }

    public static function currentUserCan(string $cap): bool
    {
        return current_user_can($cap) || current_user_can('manage_options');
    }
}
