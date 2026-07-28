<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Support;

final class TableNames
{
    public static function prefix(string $suffix): string
    {
        global $wpdb;

        return $wpdb->prefix . 'wpapm_' . $suffix;
    }

    public static function policies(): string
    {
        return self::prefix('policies');
    }

    public static function policyRevisions(): string
    {
        return self::prefix('policy_revisions');
    }

    public static function passwords(): string
    {
        return self::prefix('passwords');
    }

    public static function passkeys(): string
    {
        return self::prefix('passkeys');
    }

    public static function sessions(): string
    {
        return self::prefix('sessions');
    }

    public static function audit(): string
    {
        return self::prefix('audit');
    }

    public static function accessGroups(): string
    {
        return self::prefix('access_groups');
    }

    public static function accessGroupMembers(): string
    {
        return self::prefix('access_group_members');
    }

    public static function emailDomains(): string
    {
        return self::prefix('email_domains');
    }

    public static function appearanceProfiles(): string
    {
        return self::prefix('appearance_profiles');
    }

    public static function recovery(): string
    {
        return self::prefix('recovery');
    }

    public static function authorizedUsers(): string
    {
        return self::prefix('authorized_users');
    }
}
