<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Admin;

use WPAccessPolicyManager\Application\Feedback\ReviewPromptService;
use WPAccessPolicyManager\Application\Pepper\PepperMessageCatalog;
use WPAccessPolicyManager\Application\Pepper\PepperPoseRegistry;
use WPAccessPolicyManager\Container;
use WPAccessPolicyManager\Support\Capabilities;
use WPAccessPolicyManager\Support\NcdLabsAdminMenu;

final class AdminApp
{
    public function __construct(private readonly Container $container)
    {
    }

    public function registerMenu(): void
    {
        // Parent is ensured on admin_menu priority 5; re-check existence for suite peers.
        if (NcdLabsAdminMenu::shouldNest()) {
            add_submenu_page(
                NcdLabsAdminMenu::PARENT_SLUG,
                __('ncdLabs Site Access Policies', 'ncdlabs-site-access-policies'),
                __('Access Policies', 'ncdlabs-site-access-policies'),
                'manage_wpag',
                NcdLabsAdminMenu::PLUGIN_SLUG,
                [$this, 'render']
            );

            // WP injects parent duplicate only after the first child registers.
            NcdLabsAdminMenu::removeParentDuplicateSubmenu();

            return;
        }

        add_menu_page(
            __('ncdLabs Site Access Policies', 'ncdlabs-site-access-policies'),
            __('Access Policies', 'ncdlabs-site-access-policies'),
            'manage_wpag',
            NcdLabsAdminMenu::PLUGIN_SLUG,
            [$this, 'render'],
            'dashicons-shield',
            58
        );
    }

    public function render(): void
    {
        if (! Capabilities::currentUserCan('manage_wpag')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'ncdlabs-site-access-policies'));
        }

        echo '<div class="wrap wpapm-admin-wrap"><div id="wpapm-admin-root"></div></div>';
    }

    public function enqueue(string $hook): void
    {
        if (! str_contains($hook, 'wpapm') || str_contains($hook, StyleGuide::PAGE_SLUG)) {
            return;
        }

        if (Capabilities::currentUserCan('manage_wpag')) {
            $this->container->get(ReviewPromptService::class)->recordSession();
        }

        $assetJs = WPAPM_PLUGIN_DIR . 'build/admin.js';
        $assetCss = WPAPM_PLUGIN_DIR . 'build/admin.css';
        $verCss = file_exists($assetCss) ? (string) filemtime($assetCss) : WPAPM_VERSION;
        $verJs = file_exists($assetJs) ? (string) filemtime($assetJs) : WPAPM_VERSION;

        if (file_exists($assetCss)) {
            wp_enqueue_style('wpapm-admin', WPAPM_PLUGIN_URL . 'build/admin.css', [], $verCss);
        }

        if (file_exists($assetJs)) {
            wp_enqueue_script('wpapm-admin', WPAPM_PLUGIN_URL . 'build/admin.js', ['wp-i18n'], $verJs, true);
            wp_set_script_translations(
                'wpapm-admin',
                'ncdlabs-site-access-policies',
                WPAPM_PLUGIN_DIR . 'languages'
            );
        }

        wp_localize_script('wpapm-admin', 'wpapmAdmin', self::localizedData());
    }

    /**
     * Recolor the shared ncdLabs {n} menu glyph like dashicons (all admin screens).
     */
    public function enqueueNcdLabsMenuIcon(): void
    {
        if (! Capabilities::currentUserCan('manage_wpag')) {
            return;
        }

        if (! NcdLabsAdminMenu::shouldNest() && ! NcdLabsAdminMenu::isMenuRegistered()) {
            return;
        }

        $css = WPAPM_PLUGIN_DIR . 'resources/css/admin-ncdlabs-menu.css';
        if (! is_readable($css)) {
            return;
        }

        wp_enqueue_style(
            'wpapm-ncdlabs-menu',
            WPAPM_PLUGIN_URL . 'resources/css/admin-ncdlabs-menu.css',
            [],
            (string) filemtime($css)
        );
    }

    /**
     * Auto-fold the WordPress admin menu on plugin screens so the product right rail is primary.
     *
     * @param string $classes
     */
    public function bodyClass(string $classes): string
    {
        if (! Capabilities::currentUserCan('manage_wpag')) {
            return $classes;
        }

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if ($screen === null) {
            return $classes;
        }

        $ids = [
            'toplevel_page_' . NcdLabsAdminMenu::PLUGIN_SLUG,
            NcdLabsAdminMenu::PARENT_SLUG . '_page_' . NcdLabsAdminMenu::PLUGIN_SLUG,
            'admin_page_' . StyleGuide::PAGE_SLUG,
        ];
        if (in_array($screen->id, $ids, true)) {
            $classes .= ' folded auto-fold wpapm-admin-screen';
        }

        return $classes;
    }

    /**
     * @return array<string, mixed>
     */
    public static function localizedData(): array
    {
        $pepperCatalog = new PepperMessageCatalog();

        return [
            'root' => esc_url_raw(rest_url('wpapm/v1')),
            'nonce' => wp_create_nonce('wp_rest'),
            'adminUrl' => esc_url_raw(admin_url()),
            'pluginUrl' => WPAPM_PLUGIN_URL,
            'version' => WPAPM_VERSION,
            'wiki' => 'https://git.ncdlabs.com/ncdlabs/ncdlabs-site-access-policies/wiki',
            'upgradeUrl' => \WPAccessPolicyManager\Support\AddonRegistry::instance()->upgradeUrl('pro'),
            'features' => \WPAccessPolicyManager\Support\AddonRegistry::instance()->enabledFeatures(),
            'assets' => [
                'pepperBase' => WPAPM_PLUGIN_URL . 'resources/images/pepper/',
            ],
            'pepper' => [
                'guidanceEnabled' => (bool) get_option('wpapm_pepper_guidance', true),
                'messages' => $pepperCatalog->localizedFlat(),
                'poses' => (new PepperPoseRegistry())->all(),
            ],
            'canManage' => Capabilities::currentUserCan('manage_wpag'),
            'user' => [
                'id' => get_current_user_id(),
                'name' => wp_get_current_user()->display_name,
            ],
        ];
    }
}
