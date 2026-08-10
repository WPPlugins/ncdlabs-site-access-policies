<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Bootstrap;

use WPAccessPolicyManager\Database\Migrator;
use WPAccessPolicyManager\Support\Capabilities;
use WPAccessPolicyManager\Support\PluginLanguagePackService;

final class Activator
{
    public static function activate(): void
    {
        if (! self::meetsRequirements()) {
            deactivate_plugins(WPAPM_PLUGIN_BASENAME);
            wp_die(
                esc_html__(
                    'ncdLabs Site Access Policies requires WordPress 6.8+ and PHP 8.3+.',
                    'ncdlabs-site-access-policies'
                )
            );
        }

        Capabilities::register();

        $migrator = new Migrator();
        $migrator->run();
        $migrator->seedDefaults();

        update_option('wpapm_version', WPAPM_VERSION);
        update_option('wpapm_onboarding', true);
        add_option('wpapm_welcome_seen', false);
        update_option('wpapm_uninstall_mode', 'preserve');

        (new PluginLanguagePackService())->ensureForCurrentLocale();

        if (! wp_next_scheduled('wpapm_daily_cleanup')) {
            wp_schedule_event(time(), 'daily', 'wpapm_daily_cleanup');
        }
    }

    public static function deactivate(): void
    {
        $timestamp = wp_next_scheduled('wpapm_daily_cleanup');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'wpapm_daily_cleanup');
        }
    }

    private static function meetsRequirements(): bool
    {
        global $wp_version;

        return version_compare(PHP_VERSION, '8.3', '>=')
            && version_compare((string) $wp_version, '6.8', '>=');
    }
}
