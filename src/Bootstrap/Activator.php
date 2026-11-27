<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Bootstrap;

use WPAccessPolicyManager\Database\Migrator;
use WPAccessPolicyManager\Application\Policy\PolicyReenableService;
use WPAccessPolicyManager\Support\Capabilities;

final class Activator
{
    public static function activate(bool $networkWide = false): void
    {
        if (! self::meetsRequirements()) {
            deactivate_plugins(WPAPM_PLUGIN_BASENAME, false, $networkWide);
            wp_die(
                esc_html__(
                    'ncdLabs Site Access Policies requires WordPress 6.8+ and PHP 8.2+.',
                    'ncdlabs-site-access-policies'
                )
            );
        }

        if ($networkWide && is_multisite()) {
            $siteIds = get_sites(['fields' => 'ids', 'number' => 0]);
            foreach ($siteIds as $siteId) {
                switch_to_blog((int) $siteId);
                try {
                    self::activateCurrentSite();
                } finally {
                    restore_current_blog();
                }
            }
            return;
        }

        self::activateCurrentSite();
    }

    public static function deactivate(bool $networkWide = false): void
    {
        $clearCurrentSite = static function (): void {
            wp_clear_scheduled_hook('wpapm_daily_cleanup');
            wp_clear_scheduled_hook(PolicyReenableService::CRON_HOOK);
            delete_option('wpapm_live_trace_enabled');
            delete_option('wpapm_live_trace_until');
        };

        if ($networkWide && is_multisite()) {
            foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $siteId) {
                switch_to_blog((int) $siteId);
                try {
                    $clearCurrentSite();
                } finally {
                    restore_current_blog();
                }
            }
            return;
        }

        $clearCurrentSite();
    }

    private static function meetsRequirements(): bool
    {
        global $wp_version;

        return version_compare(PHP_VERSION, '8.2', '>=')
            && version_compare((string) $wp_version, '6.8', '>=');
    }

    private static function activateCurrentSite(): void
    {
        Capabilities::register();

        $migrator = new Migrator();
        $migrator->run();
        $migrator->seedDefaults();

        update_option('wpapm_version', WPAPM_VERSION);
        add_option('wpapm_onboarding', true);
        add_option('wpapm_welcome_seen', false);
        add_option('wpapm_uninstall_mode', 'preserve');

        if (! wp_next_scheduled('wpapm_daily_cleanup')) {
            wp_schedule_event(time(), 'daily', 'wpapm_daily_cleanup');
        }
    }

    public static function activateNewSite(int $siteId): void
    {
        $networkPlugins = get_site_option('active_sitewide_plugins', []);
        if (! is_multisite() || ! is_array($networkPlugins) || ! isset($networkPlugins[WPAPM_PLUGIN_BASENAME])) {
            return;
        }

        switch_to_blog($siteId);
        try {
            self::activateCurrentSite();
        } finally {
            restore_current_blog();
        }
    }
}
