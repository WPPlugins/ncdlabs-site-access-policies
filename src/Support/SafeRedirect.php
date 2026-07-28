<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Support;

/**
 * Validates post-auth return URLs against the site origin (and optional allowlist).
 */
final class SafeRedirect
{
    /**
     * @param list<string>|null $extraAllowedOrigins Absolute origins (scheme://host[:port])
     */
    public function sanitize(?string $url, ?array $extraAllowedOrigins = null): string
    {
        $fallback = home_url('/');
        if ($url === null || $url === '') {
            return $fallback;
        }

        $url = esc_url_raw($url);
        if ($url === '') {
            return $fallback;
        }

        // Relative path on this site.
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return home_url($url);
        }

        $parts = wp_parse_url($url);
        if (! is_array($parts) || empty($parts['host'])) {
            return $fallback;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return $fallback;
        }

        $host = strtolower((string) $parts['host']);
        $port = isset($parts['port']) ? (int) $parts['port'] : null;
        $origin = $scheme . '://' . $host . ($port ? ':' . $port : '');

        $allowed = $this->allowedOrigins($extraAllowedOrigins);
        foreach ($allowed as $allowedOrigin) {
            if (strcasecmp($origin, $allowedOrigin) === 0) {
                return $url;
            }
        }

        return $fallback;
    }

    public function currentRequestUrl(): string
    {
        $uri = RequestVars::server('REQUEST_URI', '/');
        $path = (string) (wp_parse_url($uri, PHP_URL_PATH) ?: '/');
        $query = (string) (wp_parse_url($uri, PHP_URL_QUERY) ?: '');
        $candidate = home_url($path . ($query !== '' ? '?' . $query : ''));

        return $this->sanitize($candidate);
    }

    /**
     * @param list<string>|null $extra
     * @return list<string>
     */
    private function allowedOrigins(?array $extra): array
    {
        $home = home_url('/');
        $parts = wp_parse_url($home);
        $origins = [];
        if (is_array($parts) && ! empty($parts['host'])) {
            $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));
            $host = strtolower((string) $parts['host']);
            $port = isset($parts['port']) ? (int) $parts['port'] : null;
            $origins[] = $scheme . '://' . $host . ($port ? ':' . $port : '');
        }

        $settings = get_option('wpapm_settings', []);
        if (is_array($settings) && ! empty($settings['allowed_origins']) && is_array($settings['allowed_origins'])) {
            foreach ($settings['allowed_origins'] as $origin) {
                if (is_string($origin) && $origin !== '') {
                    $origins[] = rtrim($origin, '/');
                }
            }
        }

        if (is_array($extra)) {
            foreach ($extra as $origin) {
                if (is_string($origin) && $origin !== '') {
                    $origins[] = rtrim($origin, '/');
                }
            }
        }

        return array_values(array_unique($origins));
    }
}
