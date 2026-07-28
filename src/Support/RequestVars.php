<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Support;

/**
 * Unslash + sanitize helpers for server/cookie values (PHPCS ValidatedSanitizedInput).
 *
 * Intentionally has no get()/request() helpers: those look like form input processors
 * to Plugin Check. Call sites that need query args use WordPress APIs instead
 * (get_query_var, get_current_screen, or URI-parsed query in RequestContextFactory).
 *
 * CSRF/capability checks belong on REST and admin controllers that mutate state
 * (permission_callback + X-WP-Nonce / caps).
 */
final class RequestVars
{
    public static function server(string $key, string $default = ''): string
    {
        if (! isset($_SERVER[$key]) || ! is_string($_SERVER[$key])) {
            return $default;
        }

        return sanitize_text_field(wp_unslash($_SERVER[$key]));
    }

    public static function cookie(string $key, string $default = ''): string
    {
        if (! isset($_COOKIE[$key]) || ! is_string($_COOKIE[$key])) {
            return $default;
        }

        return sanitize_text_field(wp_unslash($_COOKIE[$key]));
    }

    /** Authorization header (Bearer / Basic) — do not strip to a text field. */
    public static function authorizationHeader(): string
    {
        $header = self::server('HTTP_AUTHORIZATION');
        if ($header === '') {
            $header = self::server('REDIRECT_HTTP_AUTHORIZATION');
        }

        return $header;
    }
}
