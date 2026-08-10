<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Support;

/**
 * Exact WordPress core path detection for enforcement exemptions.
 * Substring matching is unsafe (e.g. /posts/about-wp-login.php).
 */
final class WordpressCorePath
{
    public static function isWpLoginPath(string $path): bool
    {
        $path = self::normalizePath($path);
        $basename = strtolower((string) basename($path));

        return $basename === 'wp-login.php';
    }

    /**
     * True for the WordPress login screen regardless of how the request was routed.
     */
    public static function isWpLoginRequest(): bool
    {
        if (\function_exists('is_login') && \is_login()) {
            return true;
        }

        if (isset($GLOBALS['pagenow']) && $GLOBALS['pagenow'] === 'wp-login.php') {
            return true;
        }

        $path = (string) (\wp_parse_url(RequestVars::server('REQUEST_URI', '/'), PHP_URL_PATH) ?: '/');
        if (self::isWpLoginPath($path)) {
            return true;
        }

        foreach (['SCRIPT_NAME', 'PHP_SELF'] as $key) {
            $script = (string) RequestVars::server($key, '');
            if ($script !== '' && self::isWpLoginPath($script)) {
                return true;
            }
        }

        return false;
    }

    public static function isWpAdminPath(string $path): bool
    {
        $path = self::normalizePath($path);
        $admin = self::normalizePath((string) (\wp_parse_url(\admin_url(), PHP_URL_PATH) ?: '/wp-admin'));
        $admin = rtrim($admin, '/') ?: '/wp-admin';

        return $path === $admin
            || $path === $admin . '/'
            || str_starts_with($path, $admin . '/');
    }

    private static function normalizePath(string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            return '/';
        }

        if ($path[0] !== '/') {
            $path = '/' . $path;
        }

        return $path === '/' ? '/' : rtrim($path, '/');
    }
}
