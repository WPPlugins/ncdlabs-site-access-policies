<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Infrastructure\WordPress;

use WPAccessPolicyManager\Domain\Request\AuthenticationState;
use WPAccessPolicyManager\Domain\Request\Hostname;
use WPAccessPolicyManager\Domain\Request\HttpMethod;
use WPAccessPolicyManager\Domain\Request\IpAddress;
use WPAccessPolicyManager\Domain\Request\RequestContext;
use WPAccessPolicyManager\Domain\Request\RequestPath;
use WPAccessPolicyManager\Domain\Request\RequestType;
use WPAccessPolicyManager\Domain\Request\SessionState;
use WPAccessPolicyManager\Domain\Request\UserIdentity;
use WPAccessPolicyManager\Session\SessionService;

/**
 * Builds immutable RequestContext from WordPress / server state.
 * Domain objects never call WordPress globals — this adapter does.
 *
 * When callers omit $server / $cookies / $query, values are captured and
 * sanitized key-by-key (never assigned from raw $_SERVER / $_COOKIE / $_GET).
 * Query defaults are parsed from REQUEST_URI so this factory does not read $_GET.
 *
 * Read-only request-context builder for the decision engine and simulator.
 * State-changing APIs use REST permission_callback + current_user_can + wp_rest nonce.
 */
final class WordPressRequestContextFactory
{
    /** Plugin cookies read for enforcement (legacy wpapm_* names kept for upgrades). */
    private const KNOWN_COOKIES = [
        SessionService::COOKIE, // wpapm_session
        'wpapm_partial_auth',
    ];

    /** Server keys used for host/URI/method/scheme/IP (plus HTTP_* headers). */
    private const SERVER_KEYS = [
        'HTTP_HOST',
        'REQUEST_URI',
        'REQUEST_METHOD',
        'HTTPS',
        'REQUEST_SCHEME',
        'SERVER_PORT',
        'REMOTE_ADDR',
    ];

    private const MAX_HEADER_VALUE_LEN = 2048;
    private const MAX_COOKIE_VALUE_LEN = 512;
    private const MAX_QUERY_VALUE_LEN = 2048;
    private const MAX_URI_LEN = 4096;

    /**
     * @param array<string, mixed>|null $server Pre-sanitized server map, or null to capture
     * @param array<string, mixed>|null $cookies Pre-sanitized cookie map, or null to capture known keys
     * @param array<string, mixed>|null $query Pre-sanitized query map, or null to parse from REQUEST_URI
     */
    public function fromGlobals(
        ?array $server = null,
        ?array $cookies = null,
        ?array $query = null,
        ?UserIdentity $user = null,
        ?AuthenticationState $authentication = null,
        ?SessionState $session = null,
        ?\DateTimeImmutable $timestamp = null,
        ?bool $globalObserve = null,
    ): RequestContext {
        $server = $server ?? $this->captureServer();
        $cookies = $cookies ?? $this->captureKnownCookies();

        $hostRaw = $this->serverString($server, 'HTTP_HOST');
        if ($hostRaw === '' && function_exists('home_url') && function_exists('wp_parse_url')) {
            $hostRaw = (string) (wp_parse_url(home_url(), PHP_URL_HOST) ?: '');
        }
        $hostRaw = $this->sanitizeHost($hostRaw);
        $hostRaw = $this->trustedRequestHost($hostRaw);

        $requestUri = $this->sanitizeRequestUri($this->serverString($server, 'REQUEST_URI', '/'));
        $methodRaw = $this->sanitizeMethod($this->serverString($server, 'REQUEST_METHOD', 'GET'));

        $httpsRaw = $this->serverString($server, 'HTTPS');
        $https = $httpsRaw !== '' && strtolower($httpsRaw) !== 'off';
        $scheme = $https ? 'https' : 'http';
        $requestScheme = strtolower($this->serverString($server, 'REQUEST_SCHEME'));
        if (in_array($requestScheme, ['http', 'https'], true)) {
            $scheme = $requestScheme;
        }

        $port = null;
        $portRaw = $this->serverString($server, 'SERVER_PORT');
        if ($portRaw !== '' && ctype_digit($portRaw)) {
            $portInt = (int) $portRaw;
            if ($portInt > 0 && $portInt <= 65535) {
                $port = $portInt;
            }
        }

        $headers = $this->extractHeaders($server);
        $cookieStrings = $this->sanitizeCookies($cookies);
        $query = $this->sanitizeQuery($query ?? $this->queryFromRequestUri($requestUri));

        // Do not trust X-Forwarded-For / proxy headers — REMOTE_ADDR only.
        $ip = $this->sanitizeIp($this->serverString($server, 'REMOTE_ADDR'));

        $isAjax = $this->boolFromCallable('wp_doing_ajax');
        $isCron = $this->boolFromCallable('wp_doing_cron');
        $isAdmin = $this->boolFromCallable('is_admin');
        $isRest = defined('REST_REQUEST') && REST_REQUEST;
        $isXmlRpc = defined('XMLRPC_REQUEST') && XMLRPC_REQUEST;

        $requestType = match (true) {
            $this->boolFromConstant('WP_CLI') => RequestType::Cli,
            $isCron => RequestType::Cron,
            $isXmlRpc => RequestType::XmlRpc,
            $isRest => RequestType::Rest,
            $isAjax => RequestType::Ajax,
            $isAdmin => RequestType::Admin,
            default => RequestType::Front,
        };

        $observe = $globalObserve;
        if ($observe === null) {
            $observe = function_exists('get_option')
                ? (bool) get_option('wpapm_global_observe', false)
                : false;
        }

        return new RequestContext(
            Hostname::fromString($hostRaw),
            RequestPath::fromString($requestUri),
            $requestUri,
            HttpMethod::fromString($methodRaw),
            $scheme,
            $port,
            $query,
            $headers,
            $cookieStrings,
            IpAddress::fromString($ip),
            $timestamp ?? new \DateTimeImmutable('now'),
            $user ?? $this->resolveUser(),
            $authentication ?? AuthenticationState::empty(),
            $session ?? SessionState::empty(),
            $requestType,
            $isRest,
            $isAdmin && ! $isAjax,
            $isAjax,
            $isCron,
            (bool) $isXmlRpc,
            $observe,
        );
    }

    /**
     * Build from already-normalized primitives (tests / simulator).
     *
     * @param array<string, string> $query
     * @param array<string, string> $headers
     * @param array<string, string> $cookies
     */
    public function fromNormalized(
        string $host,
        string $pathOrUri,
        string $method = 'GET',
        ?UserIdentity $user = null,
        RequestType $requestType = RequestType::Front,
        array $query = [],
        array $headers = [],
        array $cookies = [],
        string $ip = '',
        ?\DateTimeImmutable $timestamp = null,
        bool $globalObserve = false,
        ?AuthenticationState $authentication = null,
        ?SessionState $session = null,
    ): RequestContext {
        return new RequestContext(
            Hostname::fromString($host),
            RequestPath::fromString($pathOrUri),
            $pathOrUri,
            HttpMethod::fromString($method),
            'https',
            null,
            $query,
            $headers,
            $cookies,
            IpAddress::fromString($ip),
            $timestamp ?? new \DateTimeImmutable('now'),
            $user ?? UserIdentity::guest(),
            $authentication ?? AuthenticationState::empty(),
            $session ?? SessionState::empty(),
            $requestType,
            $requestType === RequestType::Rest,
            $requestType === RequestType::Admin,
            $requestType === RequestType::Ajax,
            $requestType === RequestType::Cron,
            $requestType === RequestType::XmlRpc,
            $globalObserve,
        );
    }

    /**
     * Capture and sanitize only the server keys this plugin consumes.
     *
     * @return array<string, string>
     */
    private function captureServer(): array
    {
        $out = [];
        foreach (self::SERVER_KEYS as $key) {
            if (! isset($_SERVER[$key]) || (! is_string($_SERVER[$key]) && ! is_numeric($_SERVER[$key]))) {
                continue;
            }
            $out[$key] = sanitize_text_field(wp_unslash((string) $_SERVER[$key]));
        }

        foreach (array_keys($_SERVER) as $key) {
            if (! is_string($key) || ! str_starts_with($key, 'HTTP_')) {
                continue;
            }
            if (in_array($key, ['HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED_PROTO', 'HTTP_X_FORWARDED_HOST', 'HTTP_X_REAL_IP'], true)) {
                continue;
            }
            if (! isset($_SERVER[$key]) || (! is_string($_SERVER[$key]) && ! is_numeric($_SERVER[$key]))) {
                continue;
            }
            $raw = sanitize_text_field(wp_unslash((string) $_SERVER[$key]));
            if (strlen($raw) > self::MAX_HEADER_VALUE_LEN) {
                $raw = substr($raw, 0, self::MAX_HEADER_VALUE_LEN);
            }
            $out[$key] = $raw;
        }

        return $out;
    }

    /**
     * @return array<string, string>
     */
    private function captureKnownCookies(): array
    {
        $out = [];
        foreach (self::KNOWN_COOKIES as $name) {
            if (! isset($_COOKIE[$name]) || (! is_string($_COOKIE[$name]) && ! is_numeric($_COOKIE[$name]))) {
                continue;
            }
            $out[$name] = sanitize_text_field(wp_unslash((string) $_COOKIE[$name]));
        }

        return $out;
    }

    /**
     * Parse query string from REQUEST_URI — avoids reading $_GET.
     *
     * @return array<string, mixed>
     */
    private function queryFromRequestUri(string $requestUri): array
    {
        $qs = function_exists('wp_parse_url')
            ? wp_parse_url($requestUri, PHP_URL_QUERY)
            : parse_url($requestUri, PHP_URL_QUERY);
        if (! is_string($qs) || $qs === '') {
            return [];
        }

        $parsed = [];
        if (function_exists('wp_parse_str')) {
            wp_parse_str($qs, $parsed);
        } else {
            parse_str($qs, $parsed);
        }

        return $parsed;
    }

    private function resolveUser(): UserIdentity
    {
        $loggedIn = $this->boolFromCallable('is_user_logged_in');
        if (! $loggedIn) {
            return UserIdentity::guest();
        }

        $userId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if ($userId <= 0 || ! function_exists('get_userdata')) {
            return new UserIdentity(true, $userId > 0 ? $userId : null, '', '', [], []);
        }

        $user = get_userdata($userId);
        if (! $user) {
            return new UserIdentity(true, $userId, '', '', [], []);
        }

        $email = (string) ($user->user_email ?? '');
        if ($email !== '' && function_exists('sanitize_email')) {
            $email = sanitize_email($email);
        }
        $domain = '';
        if ($email !== '' && str_contains($email, '@')) {
            $domain = \WPAccessPolicyManager\Support\EmailAddress::domain($email);
        }

        $roles = array_values(array_map('strval', (array) ($user->roles ?? [])));
        $capabilities = [];
        if (isset($user->allcaps) && is_array($user->allcaps)) {
            foreach ($user->allcaps as $cap => $granted) {
                if ($granted) {
                    $capabilities[] = (string) $cap;
                }
            }
        }

        return new UserIdentity(true, $userId, $email, $domain, $roles, $capabilities);
    }

    /**
     * @param array<string, mixed> $server
     * @return array<string, string>
     */
    private function extractHeaders(array $server): array
    {
        $headers = [];
        foreach ($server as $key => $value) {
            if (! is_string($key) || ! str_starts_with($key, 'HTTP_')) {
                continue;
            }
            // Skip hop-by-hop / proxy-controlled headers — not trusted for decisions.
            if (in_array($key, ['HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED_PROTO', 'HTTP_X_FORWARDED_HOST', 'HTTP_X_REAL_IP'], true)) {
                continue;
            }
            if (! is_string($value) && ! is_numeric($value)) {
                continue;
            }
            $raw = $this->unslash((string) $value);
            if (strlen($raw) > self::MAX_HEADER_VALUE_LEN) {
                $raw = substr($raw, 0, self::MAX_HEADER_VALUE_LEN);
            }
            $name = strtolower(str_replace('_', '-', substr($key, 5)));
            $headers[$name] = function_exists('sanitize_text_field')
                ? sanitize_text_field($raw)
                : trim($raw);
        }

        return $headers;
    }

    /**
     * @param array<string, mixed> $cookies
     * @return array<string, string>
     */
    private function sanitizeCookies(array $cookies): array
    {
        $out = [];
        foreach (self::KNOWN_COOKIES as $name) {
            if (! isset($cookies[$name])) {
                continue;
            }
            $value = $cookies[$name];
            if (! is_string($value) && ! is_numeric($value)) {
                continue;
            }
            $raw = $this->unslash((string) $value);
            if ($raw === '' || strlen($raw) > self::MAX_COOKIE_VALUE_LEN) {
                continue;
            }
            // Session / partial-auth tokens are hex or opaque; reject control chars.
            if (! preg_match('/^[A-Za-z0-9._\-+=\/]+$/', $raw)) {
                continue;
            }
            $out[$name] = $raw;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $get
     * @return array<string, string>
     */
    private function sanitizeQuery(array $get): array
    {
        $query = [];
        foreach ($get as $key => $value) {
            if (! is_string($key) || $key === '') {
                continue;
            }
            $safeKey = function_exists('sanitize_key') ? sanitize_key($key) : preg_replace('/[^a-z0-9_\-]/i', '', $key);
            if (! is_string($safeKey) || $safeKey === '') {
                continue;
            }
            if (! is_string($value) && ! is_numeric($value)) {
                continue;
            }
            $raw = $this->unslash((string) $value);
            if (strlen($raw) > self::MAX_QUERY_VALUE_LEN) {
                $raw = substr($raw, 0, self::MAX_QUERY_VALUE_LEN);
            }
            $query[$safeKey] = function_exists('sanitize_text_field')
                ? sanitize_text_field($raw)
                : trim($raw);
        }

        return $query;
    }

    /**
     * @param array<string, mixed> $server
     */
    private function serverString(array $server, string $key, string $default = ''): string
    {
        if (! isset($server[$key]) || (! is_string($server[$key]) && ! is_numeric($server[$key]))) {
            return $default;
        }

        return $this->unslash((string) $server[$key]);
    }

    private function sanitizeHost(string $host): string
    {
        $host = trim($host);
        if ($host === '') {
            return '';
        }
        // Strip credentials / path fragments if a malformed Host sneaks in.
        $host = preg_replace('#^https?://#i', '', $host) ?? $host;
        $host = explode('/', $host, 2)[0];
        $host = explode('?', $host, 2)[0];
        $host = explode('#', $host, 2)[0];

        return function_exists('sanitize_text_field')
            ? sanitize_text_field($host)
            : $host;
    }

    /**
     * Use the canonical WordPress host unless the request host is explicitly trusted.
     * Sites with validated aliases or reverse proxies can extend the allowlist via
     * `wpapm_trusted_request_hosts`.
     */
    private function trustedRequestHost(string $requestHost): string
    {
        if (! function_exists('home_url') || ! function_exists('wp_parse_url')) {
            return $requestHost;
        }

        $canonical = $this->sanitizeHost((string) (wp_parse_url(home_url('/'), PHP_URL_HOST) ?: ''));
        if ($canonical === '') {
            return $requestHost;
        }

        $trusted = function_exists('apply_filters')
            ? apply_filters('wpapm_trusted_request_hosts', [$canonical])
            : [$canonical];
        if (! is_array($trusted)) {
            $trusted = [$canonical];
        }
        $trustedHosts = array_map(
            static fn ($host): string => Hostname::normalize(is_string($host) ? $host : ''),
            $trusted
        );

        return in_array(Hostname::normalize($requestHost), $trustedHosts, true) ? $requestHost : $canonical;
    }

    private function sanitizeRequestUri(string $uri): string
    {
        $uri = trim($uri);
        if ($uri === '') {
            return '/';
        }
        if (strlen($uri) > self::MAX_URI_LEN) {
            $uri = substr($uri, 0, self::MAX_URI_LEN);
        }
        // Keep path + query for RequestPath / rawUri consumers; strip CRLF.
        $uri = str_replace(["\r", "\n", "\0"], '', $uri);

        return $uri !== '' ? $uri : '/';
    }

    private function sanitizeMethod(string $method): string
    {
        $method = strtoupper(trim($method));
        if ($method === '') {
            return 'GET';
        }
        $allowed = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'];
        if (in_array($method, $allowed, true)) {
            return $method;
        }
        // HttpMethod also allows extension methods matching this pattern.
        if (preg_match('/^[A-Z][A-Z0-9-]{0,31}$/', $method)) {
            return $method;
        }

        return 'GET';
    }

    private function sanitizeIp(string $ip): string
    {
        $ip = trim($ip);
        if ($ip === '') {
            return '';
        }
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return '';
        }

        return $ip;
    }

    private function unslash(string $value): string
    {
        return function_exists('wp_unslash') ? wp_unslash($value) : stripslashes($value);
    }

    private function boolFromCallable(string $function): bool
    {
        return function_exists($function) ? (bool) $function() : false;
    }

    private function boolFromConstant(string $name): bool
    {
        return defined($name) && constant($name);
    }
}
