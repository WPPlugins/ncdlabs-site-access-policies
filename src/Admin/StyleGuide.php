<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Admin;

use WPAccessPolicyManager\Support\Capabilities;

/**
 * Quiet, unadvertised style guide for developers.
 *
 * Reachable at admin.php?page=wpapm-style-guide — not registered in menus.
 */
final class StyleGuide
{
    public const PAGE_SLUG = 'wpapm-style-guide';

    public function register(): void
    {
        add_action('admin_menu', [$this, 'registerHiddenPage'], 99);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
    }

    /**
     * Registers a page slug without a visible menu entry.
     */
    public function registerHiddenPage(): void
    {
        add_submenu_page(
            null,
            __('Style guide', 'ncdlabs-site-access-policies'),
            __('Style guide', 'ncdlabs-site-access-policies'),
            'manage_wpag',
            self::PAGE_SLUG,
            [$this, 'render']
        );
    }

    public function enqueueAssets(string $hook): void
    {
        if (! str_contains($hook, self::PAGE_SLUG)) {
            return;
        }

        if (! Capabilities::currentUserCan('manage_wpag')) {
            return;
        }

        $css = $this->assetPath('admin.css');
        $js = $this->assetPath('style-guide.js');
        if ($css === null || $js === null) {
            return;
        }

        wp_enqueue_style(
            'wpapm-style-guide',
            $css['url'],
            [],
            $css['ver']
        );
        wp_enqueue_script(
            'wpapm-style-guide',
            $js['url'],
            ['wp-i18n'],
            $js['ver'],
            true
        );
        wp_set_script_translations(
            'wpapm-style-guide',
            'ncdlabs-site-access-policies',
            WPAPM_PLUGIN_DIR . 'languages'
        );
        wp_add_inline_script(
            'wpapm-style-guide',
            'window.wpapmAdmin = ' . wp_json_encode(AdminApp::localizedData()) . ';',
            'before'
        );
    }

    public function render(): void
    {
        if (! Capabilities::currentUserCan('manage_wpag')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'ncdlabs-site-access-policies'));
        }

        echo '<div class="wrap"><div id="wpapm-style-guide-root" data-testid="style-guide-root"></div></div>';
    }

    /**
     * @return array{url: string, ver: string}|null
     */
    private function assetPath(string $builtName): ?array
    {
        $built = WPAPM_PLUGIN_DIR . 'build/' . $builtName;
        if (! is_readable($built)) {
            return null;
        }

        return [
            'url' => WPAPM_PLUGIN_URL . 'build/' . $builtName,
            'ver' => (string) filemtime($built),
        ];
    }
}
