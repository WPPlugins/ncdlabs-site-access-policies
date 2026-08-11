<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Support;

/**
 * Detect and normalize the site login address for enforcement whitelisting.
 *
 * Detection uses wp_login_url() so security plugins that filter the login URL are respected.
 * Path matching is exact (no substring) to avoid exemption evasion.
 */
final class LoginUrl
{
    /**
     * Absolute login URL currently advertised by WordPress (may be filtered).
     */
    public static function detectUrl(): string
    {
        if (\function_exists('wp_login_url')) {
            return (string) \wp_login_url();
        }

        return (string) \home_url('/wp-login.php');
    }

    /**
     * Path portion of the detected login URL (e.g. /wp-login.php or /secret-login).
     */
    public static function detectPath(): string
    {
        return self::pathFrom(self::detectUrl());
    }

    /**
     * @return array{url: string, path: string}
     */
    public static function detect(): array
    {
        $url = self::detectUrl();

        return [
            'url' => $url,
            'path' => self::pathFrom($url),
        ];
    }

    /**
     * Normalize a user-entered login address to a same-site path for storage.
     * Returns empty string when invalid or off-site.
     */
    public static function sanitize(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }

        if (str_starts_with($raw, '//') || preg_match('#^(javascript|data|vbscript):#i', $raw) === 1) {
            return '';
        }

        if (preg_match('#^https?://#i', $raw) === 1) {
            $homeHost = (string) (\wp_parse_url(\home_url(), PHP_URL_HOST) ?: '');
            $targetHost = (string) (\wp_parse_url($raw, PHP_URL_HOST) ?: '');
            if ($homeHost === '' || $targetHost === '' || strcasecmp($homeHost, $targetHost) !== 0) {
                return '';
            }

            return self::pathFrom($raw);
        }

        // Relative / absolute path on this site.
        if ($raw[0] !== '/') {
            $raw = '/' . $raw;
        }

        return self::normalizePath((string) (\wp_parse_url($raw, PHP_URL_PATH) ?: $raw));
    }

    public static function isValid(string $raw): bool
    {
        return self::sanitize($raw) !== '';
    }

    /**
     * Exact path match between a request path and a stored/detected login address.
     */
    public static function requestPathMatches(string $requestPath, string $loginUrlOrPath): bool
    {
        $loginPath = self::pathFrom($loginUrlOrPath);
        if ($loginPath === '' || $loginPath === '/') {
            return false;
        }

        return self::normalizePath($requestPath) === $loginPath;
    }

    /**
     * Build a safe login redirect URL, preferring WordPress when the confirmed path matches detection.
     */
    public static function buildRedirectUrl(string $confirmedLoginUrlOrPath, string $returnUrl): string
    {
        $confirmedPath = self::sanitize($confirmedLoginUrlOrPath);
        $detectedPath = self::detectPath();

        if ($confirmedPath === '' || $confirmedPath === $detectedPath) {
            return \function_exists('wp_login_url')
                ? (string) \wp_login_url($returnUrl)
                : \add_query_arg('redirect_to', $returnUrl, self::detectUrl());
        }

        $base = (string) \home_url($confirmedPath);

        return \add_query_arg('redirect_to', $returnUrl, $base);
    }

    /**
     * Ensure behavior.login_url is present when WordPress login is an auth method.
     *
     * @param array<string, mixed> $behavior
     * @param list<string> $methods
     * @return array<string, mixed>
     */
    public static function ensureBehaviorLoginUrl(array $behavior, array $methods): array
    {
        if (! \in_array('wordpress_login', $methods, true)) {
            return $behavior;
        }

        $raw = trim((string) ($behavior['login_url'] ?? ''));
        if ($raw === '') {
            $behavior['login_url'] = self::detectPath();

            return $behavior;
        }

        $sanitized = self::sanitize($raw);
        $behavior['login_url'] = $sanitized !== '' ? $sanitized : self::detectPath();

        return $behavior;
    }

    public static function pathFrom(string $urlOrPath): string
    {
        $urlOrPath = trim($urlOrPath);
        if ($urlOrPath === '') {
            return '';
        }

        $path = (string) (\wp_parse_url($urlOrPath, PHP_URL_PATH) ?: '');
        if ($path === '' && $urlOrPath[0] === '/') {
            $path = $urlOrPath;
        }
        if ($path === '' && ! preg_match('#^https?://#i', $urlOrPath)) {
            $path = '/' . ltrim($urlOrPath, '/');
        }

        return self::normalizePath($path);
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
