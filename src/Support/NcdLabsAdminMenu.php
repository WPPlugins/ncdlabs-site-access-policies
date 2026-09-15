<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Support;

/**
 * Shared ncdLabs WordPress admin menu folder convention.
 *
 * Aligned with ncdLabs Assure (`NcdLabsMenuFolder`):
 * - Parent slug {@see self::PARENT_SLUG}
 * - Per-plugin opt-in {@see self::OPTION_KEY}
 * - Shared presence {@see self::SHARED_OPTION} written only when the folder is registered
 * - Nest when opted in or the folder already exists
 */
final class NcdLabsAdminMenu
{
    public const PARENT_SLUG = 'ncdlabs';

    public const SHARED_OPTION = 'ncdlabs_admin_menu_folder';

    public const OPTION_KEY = 'wpapm_ncdlabs_admin_menu';

    public const CREATED_BY = 'wpapm';

    public const PLUGIN_SLUG = 'wpapm';

    /** Relative path to the monochrome ncdLabs menu glyph (transparent; recolored like dashicons). */
    public const MENU_ICON_RELATIVE = 'resources/images/brand/ncdlabs-menu-icon.svg';

    public static function createEnabled(): bool
    {
        return (bool) get_option(self::OPTION_KEY, false);
    }

    /**
     * Persist this plugin's preference. Shared presence is synced when the menu is registered.
     */
    public static function setCreateEnabled(bool $enabled): void
    {
        update_option(self::OPTION_KEY, $enabled, false);

        if (! $enabled) {
            self::maybeClearSharedMark(self::CREATED_BY);
        }
    }

    /**
     * Icon for the shared ncdLabs admin menu (base64 SVG data URI, dashicon fallback).
     */
    public static function menuIcon(): string
    {
        if (! defined('WPAPM_PLUGIN_DIR')) {
            return 'dashicons-admin-generic';
        }

        $path = WPAPM_PLUGIN_DIR . self::MENU_ICON_RELATIVE;
        if (! is_readable($path)) {
            return 'dashicons-admin-generic';
        }

        $svg = file_get_contents($path);
        if (! is_string($svg) || trim($svg) === '') {
            return 'dashicons-admin-generic';
        }

        // Dashicon idle gray — CSS mask/currentColor handles hover and current states.
        $svg = (string) preg_replace('/fill="#000"/', 'fill="#a7aaad"', $svg, 1);

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    public static function isMenuRegistered(): bool
    {
        global $admin_page_hooks, $menu;

        if (isset($admin_page_hooks[self::PARENT_SLUG])) {
            return true;
        }

        if (is_array($menu)) {
            foreach ($menu as $item) {
                if (is_array($item) && isset($item[2]) && (string) $item[2] === self::PARENT_SLUG) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Whether a peer ncdLabs plugin already created (or claimed) the folder.
     * Used for setup-wizard skip and Settings copy — not this plugin's own opt-in.
     */
    public static function folderFromPeer(): bool
    {
        $shared = get_option(self::SHARED_OPTION, false);
        $createdBy = '';

        if (is_array($shared) && ! empty($shared['enabled'])) {
            $createdBy = (string) ($shared['created_by'] ?? '');
            if ($createdBy !== '' && $createdBy !== self::CREATED_BY) {
                return true;
            }
        }

        if (self::isMenuRegistered() && $createdBy !== self::CREATED_BY) {
            return true;
        }

        return false;
    }

    public static function folderExists(): bool
    {
        if (self::isMenuRegistered()) {
            return true;
        }

        $shared = get_option(self::SHARED_OPTION, false);
        if (is_array($shared) && ! empty($shared['enabled'])) {
            return true;
        }

        return (bool) $shared;
    }

    /** @deprecated Use {@see folderExists()}. */
    public static function parentExists(): bool
    {
        return self::folderExists();
    }

    public static function shouldNest(): bool
    {
        return self::createEnabled() || self::folderExists();
    }

    /**
     * Ensure the shared top-level folder is registered when this plugin should host or join it.
     */
    public static function ensureParent(): void
    {
        if (! self::shouldNest()) {
            return;
        }

        global $admin_page_hooks;
        if (isset($admin_page_hooks[self::PARENT_SLUG])) {
            self::markFolderShared(self::CREATED_BY);

            return;
        }

        add_menu_page(
            'ncdLabs',
            'ncdLabs',
            'manage_wpag',
            self::PARENT_SLUG,
            [self::class, 'renderParentRedirect'],
            self::menuIcon(),
            58
        );

        self::markFolderShared(self::CREATED_BY);
        do_action('ncdlabs_admin_menu_created', self::PARENT_SLUG);
    }

    /**
     * WordPress injects a parent-slug duplicate submenu when the first child uses a
     * different slug — remove it after the product submenu is registered.
     */
    public static function removeParentDuplicateSubmenu(): void
    {
        remove_submenu_page(self::PARENT_SLUG, self::PARENT_SLUG);
    }

    public static function renderParentRedirect(): void
    {
        if (! Capabilities::currentUserCan('manage_wpag')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'ncdlabs-site-access-policies'));
        }

        wp_safe_redirect(admin_url('admin.php?page=' . self::PLUGIN_SLUG));
        exit;
    }

    /**
     * @return array{enabled: bool, folder_exists: bool, nested: bool, parent_slug: string}
     */
    public static function adminConfig(): array
    {
        $nested = self::shouldNest();

        return [
            'enabled' => self::createEnabled(),
            // UI / wizard: only true when another plugin (or its menu) already owns the folder.
            'folder_exists' => self::folderFromPeer(),
            'nested' => $nested,
            'parent_slug' => $nested ? self::PARENT_SLUG : self::PLUGIN_SLUG,
        ];
    }

    private static function markFolderShared(string $createdBy): void
    {
        $existing = get_option(self::SHARED_OPTION, false);
        $payload = [
            'enabled' => true,
            'slug' => self::PARENT_SLUG,
            'created_by' => $createdBy,
        ];

        if (is_array($existing) && ! empty($existing['created_by']) && $existing['created_by'] !== self::CREATED_BY) {
            $payload['created_by'] = (string) $existing['created_by'];
        }

        update_option(self::SHARED_OPTION, $payload, false);
    }

    private static function maybeClearSharedMark(string $plugin): void
    {
        $existing = get_option(self::SHARED_OPTION, false);
        if (! is_array($existing)) {
            if ($existing) {
                delete_option(self::SHARED_OPTION);
            }

            return;
        }

        $createdBy = (string) ($existing['created_by'] ?? '');
        if ($createdBy === $plugin || $createdBy === '') {
            delete_option(self::SHARED_OPTION);
        }
    }
}
