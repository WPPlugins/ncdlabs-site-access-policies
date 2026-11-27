<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Policy;

use WPAccessPolicyManager\Support\LoginUrl;
use WPAccessPolicyManager\Support\RequestVars;

use WPAccessPolicyManager\Application\Challenge\ChallengePresentationAdapter;
use WPAccessPolicyManager\Application\Decision\DecisionEngine;
use WPAccessPolicyManager\Audit\AuditService;
use WPAccessPolicyManager\ServiceLocator;
use WPAccessPolicyManager\Domain\Decision\AccessDecision;
use WPAccessPolicyManager\Infrastructure\Policy\PolicySnapshotMapper;
use WPAccessPolicyManager\Infrastructure\WordPress\WordPressRequestContextFactory;
use WPAccessPolicyManager\Session\SessionService;
use WP_REST_Request;
use WP_REST_Response;

final class Enforcement
{
    public function __construct(private readonly ServiceLocator $container)
    {
    }

    public function maybeEnforce(): void
    {
        if (is_admin() && ! wp_doing_ajax()) {
            return;
        }

        if (wp_doing_cron()) {
            return;
        }

        if (wp_doing_ajax()) {
            $this->maybeEnforceAjax();

            return;
        }

        if ($this->isExemptRequest()) {
            return;
        }

        $this->enforceCurrentRequest(true);
    }

    /**
     * Guard admin-ajax.php (template_redirect does not run there).
     */
    public function maybeEnforceAjax(): void
    {
        if (! wp_doing_ajax()) {
            return;
        }

        if ($this->isAllowlistedCoreAjax()) {
            return;
        }

        if ($this->isExemptRequest()) {
            return;
        }

        $decision = $this->enforceCurrentRequest(false);
        if ($decision === 'allow') {
            return;
        }

        $status = $decision === 'deny' ? 403 : 401;
        $message = $decision === 'deny'
            ? __('Access denied.', 'ncdlabs-site-access-policies')
            : __('Authentication required.', 'ncdlabs-site-access-policies');

        status_header($status);
        nocache_headers();
        wp_send_json_error([
            'code' => $decision === 'deny' ? 'wpapm_denied' : 'wpapm_forbidden',
            'message' => $message,
        ], $status);
    }

    /**
     * REST pre-dispatch guard for protected resources.
     */
    public function filterRestPreDispatch(mixed $result, mixed $server, WP_REST_Request $request): mixed
    {
        if ($result !== null) {
            return $result;
        }

        $route = $request->get_route();
        if (str_starts_with($route, '/wpapm/v1/auth/') || str_starts_with($route, '/wpapm/v1/scim')) {
            return $result;
        }

        // Deactivation survey is available to anyone who can deactivate plugins.
        if (
            str_starts_with($route, '/wpapm/v1/deactivate-feedback')
            && is_user_logged_in()
            && current_user_can('activate_plugins')
        ) {
            return $result;
        }

        // Admin-authenticated plugin management API remains available.
        if (str_starts_with($route, '/wpapm/v1/') && is_user_logged_in() && current_user_can('manage_wpag')) {
            return $result;
        }

        if ($this->isExemptRequest()) {
            return $result;
        }

        $decision = $this->enforceCurrentRequest(false);
        if ($decision === 'allow') {
            return $result;
        }

        $status = $decision === 'deny' ? 403 : 401;

        return new WP_REST_Response([
            'code' => $decision === 'deny' ? 'wpapm_denied' : 'wpapm_forbidden',
            'message' => $decision === 'deny'
                ? __('Access denied.', 'ncdlabs-site-access-policies')
                : __('Authentication required.', 'ncdlabs-site-access-policies'),
        ], $status);
    }

    /**
     * Core admin-ajax probes we must not block (heartbeat, etc.).
     *
     * Reads action the same way admin-ajax.php routes — not a plugin form handler.
     * Heartbeat requires WordPress's heartbeat nonce; other allowlisted actions require
     * a logged-in user with the read capability.
     */
    private function isAllowlistedCoreAjax(): bool
    {
        $action = '';
        if (isset($_REQUEST['action']) && is_string($_REQUEST['action'])) {
            $action = sanitize_key(wp_unslash($_REQUEST['action']));
        }

        if ($action === '' || ! $this->isAllowedAjaxAction($action)) {
            return false;
        }

        if ($action === 'heartbeat') {
            $nonce = '';
            if (isset($_REQUEST['_nonce']) && is_string($_REQUEST['_nonce'])) {
                $nonce = sanitize_text_field(wp_unslash($_REQUEST['_nonce']));
            }

            return $nonce !== '' && (bool) wp_verify_nonce($nonce, 'heartbeat-nonce');
        }

        return is_user_logged_in() && current_user_can('read');
    }

    private function isAllowedAjaxAction(string $action): bool
    {
        if ($action === '') {
            return false;
        }

        $allow = [
            'heartbeat',
            'wp-compression-test',
            'logged-in',
        ];

        /** @var list<string> $allow */
        $allow = apply_filters('wpapm_allowed_ajax_actions', $allow);

        return in_array($action, $allow, true);
    }

    /**
     * @return 'allow'|'challenge'|'deny'
     */
    private function enforceCurrentRequest(bool $renderChallenge): string
    {
        /** @var WordPressRequestContextFactory $contexts */
        $contexts = $this->container->get(WordPressRequestContextFactory::class);
        /** @var DecisionEngine $engine */
        $engine = $this->container->get(DecisionEngine::class);
        /** @var \WPAccessPolicyManager\Application\Trace\EvaluationTraceContext $traceCtx */
        $traceCtx = $this->container->get(\WPAccessPolicyManager\Application\Trace\EvaluationTraceContext::class);
        /** @var \WPAccessPolicyManager\Application\Trace\EvaluationTraceDiagnosticsApi $traceApi */
        $traceApi = $this->container->get(\WPAccessPolicyManager\Application\Trace\EvaluationTraceDiagnosticsApi::class);

        $liveTrace = $traceApi->isLiveTracingEnabled();
        if ($liveTrace) {
            $traceCtx->begin();
        }

        try {
            $decision = $engine->decide($contexts->fromGlobals());
            if ($liveTrace) {
                $completed = $traceCtx->finish(
                    $decision->outcome->value,
                    $decision->reasonCode->value,
                    ['source' => 'live'],
                );
                if ($completed !== null) {
                    $traceApi->remember($completed);
                }
            }

            return $this->applyAccessDecision($decision, $renderChallenge);
        } finally {
            if ($liveTrace) {
                $traceCtx->clear();
            }
        }
    }

    /**
     * Side effects only — authorization already decided by DecisionEngine.
     *
     * @return 'allow'|'challenge'|'deny'
     */
    private function applyAccessDecision(AccessDecision $decision, bool $renderChallenge): string
    {
        /** @var AuditService $audit */
        $audit = $this->container->get(AuditService::class);
        $legacy = $this->presentationPolicyArray($decision);

        if ($decision->observeMode) {
            $would = (string) ($decision->diagnostics['would_outcome'] ?? 'allow');
            $audit->log('policy_matched', [
                'policy_id' => $decision->match->policyId,
                'result' => 'observe',
                'reason' => sprintf(
                    /* translators: %s: value */
                    __('Observe mode — would %s', 'ncdlabs-site-access-policies'),
                    $would
                ),
                'metadata' => [
                    'decision' => $would,
                    'host' => $decision->diagnostics['host'] ?? null,
                    'path' => $decision->diagnostics['path'] ?? null,
                    'reason_code' => $decision->reasonCode->value,
                ],
            ]);

            return 'allow';
        }

        if ($decision->isDeny()) {
            if ($renderChallenge) {
                $reason = $decision->usedDefaultPolicy ? 'default_deny' : 'denied';
                if (is_array($legacy)) {
                    $this->deny($legacy, $reason);
                }
                // Fail closed: ConfigurationError and other denials without a presentation
                // policy must still terminate ordinary page requests.
                $this->denyGeneric($reason);
            }

            return 'deny';
        }

        if ($decision->isChallenge()) {
            $audit->log('policy_matched', [
                'policy_id' => $decision->match->policyId,
                'result' => 'challenge',
                'reason' => __('Authentication required', 'ncdlabs-site-access-policies'),
            ]);

            if ($renderChallenge) {
                if (is_array($legacy)) {
                    $this->container->get(ChallengePresentationAdapter::class)
                        ->presentHtmlChallenge($decision->challenge, $legacy);
                }
                // Challenge without a presentation policy cannot safely continue.
                $this->denyGeneric('challenge_unavailable');
            }

            return 'challenge';
        }

        if ($decision->createWordpressSession && is_array($legacy)) {
            /** @var SessionService $sessions */
            $sessions = $this->container->get(SessionService::class);
            $sessions->create([
                'policy_id' => $legacy['id'],
                'session_type' => 'wordpress',
                'auth_method' => 'wordpress_login',
                'wp_user_id' => get_current_user_id(),
                'ttl' => (int) ($legacy['behavior']['session_duration'] ?? $decision->sessionDuration ?: 86400),
                'idle_timeout' => (int) ($legacy['behavior']['idle_timeout'] ?? $decision->idleTimeout ?: 3600),
            ]);
        }

        return 'allow';
    }

    /**
     * @return array<string, mixed>|null
     */
    private function presentationPolicyArray(AccessDecision $decision): ?array
    {
        if ($decision->policy === null) {
            return null;
        }

        /** @var PolicySnapshotMapper $mapper */
        $mapper = $this->container->get(PolicySnapshotMapper::class);

        return $mapper->toPresentationArray($decision->policy);
    }

    private function isExemptRequest(): bool
    {
        if (defined('WP_CLI') && WP_CLI) {
            return true;
        }

        /** @var \WPAccessPolicyManager\Multisite\MultisiteService $ms */
        $ms = $this->container->get(\WPAccessPolicyManager\Multisite\MultisiteService::class);
        if ($ms->shouldBypass()) {
            return true;
        }

        $path = (string) (wp_parse_url(RequestVars::server('REQUEST_URI', '/'), PHP_URL_PATH) ?: '/');

        // Exact login script only — substring matches let content paths evade policies.
        if (\WPAccessPolicyManager\Support\WordpressCorePath::isWpLoginRequest()) {
            return true;
        }

        // Confirmed / detected login path (custom login URLs from filters or policy setup).
        if ($this->isWhitelistedLoginPath($path)) {
            return true;
        }

        // Lockout prevention: administrators retain wp-admin access (path under admin_url only).
        if (\WPAccessPolicyManager\Support\WordpressCorePath::isWpAdminPath($path) && is_user_logged_in()
            && (current_user_can('manage_options') || current_user_can('manage_wpag'))) {
            return true;
        }

        $recovery = $this->publicQueryVar('wpapm_recovery');
        if ($recovery !== '') {
            return $this->handleRecoveryParam($recovery);
        }

        $verifyEmail = $this->publicQueryVar('wpapm_verify_email');
        if ($verifyEmail !== '') {
            return $this->handleEmailVerifyParam($verifyEmail);
        }

        return (bool) apply_filters('wpapm_exempt_request', false);
    }

    /**
     * Public query vars registered in Hooks (virtual-page style — not raw $_GET).
     * Falls back to parsing REQUEST_URI when the main query has not populated the var.
     */
    private function publicQueryVar(string $name): string
    {
        if (function_exists('get_query_var')) {
            $value = get_query_var($name, '');
            if (is_string($value) || is_numeric($value)) {
                $sanitized = sanitize_text_field(wp_unslash((string) $value));
                if ($sanitized !== '') {
                    return $sanitized;
                }
            }
        }

        $uri = RequestVars::server('REQUEST_URI', '/');
        $qs = (string) (wp_parse_url($uri, PHP_URL_QUERY) ?: '');
        if ($qs === '') {
            return '';
        }

        $parsed = [];
        wp_parse_str($qs, $parsed);
        if (! isset($parsed[$name]) || (! is_string($parsed[$name]) && ! is_numeric($parsed[$name]))) {
            return '';
        }

        return sanitize_text_field(wp_unslash((string) $parsed[$name]));
    }

    private function handleEmailVerifyParam(string $token): bool
    {
        if ($token === '') {
            return false;
        }

        $confirmed = $this->container->get(\WPAccessPolicyManager\Auth\ChallengeAuthenticationService::class)
            ->tryConfirmVerifiedEmail($token);

        $this->removeSensitiveQueryParameter('wpapm_verify_email');

        return $confirmed;
    }

    private function handleRecoveryParam(string $code): bool
    {
        if ($code === '' || $code === '1') {
            return false;
        }

        $result = $this->container->get(\WPAccessPolicyManager\Auth\ChallengeAuthenticationService::class)
            ->consumeRecoveryCode($code, 'query_param');

        $this->removeSensitiveQueryParameter('wpapm_recovery');

        return ($result['status'] ?? '') === 'ok';
    }

    /** Remove one-time credentials from browser history and prevent referrer forwarding. */
    private function removeSensitiveQueryParameter(string $parameter): void
    {
        if (headers_sent()) {
            return;
        }

        header('Referrer-Policy: no-referrer');
        wp_safe_redirect(remove_query_arg($parameter), 303);
        exit;
    }

    /**
     * Exempt the site login path so WordPress-login challenges cannot redirect-loop.
     * Always includes the path from wp_login_url() (runtime fallback for existing policies)
     * plus any per-policy confirmed behavior.login_url values.
     */
    private function isWhitelistedLoginPath(string $requestPath): bool
    {
        if (LoginUrl::requestPathMatches($requestPath, LoginUrl::detectPath())) {
            return true;
        }

        try {
            /** @var PolicyRepository $policies */
            $policies = $this->container->get(PolicyRepository::class);
        } catch (\Throwable) {
            return false;
        }

        $loginUrls = null;
        if (function_exists('wp_cache_get')) {
            $cached = wp_cache_get('wpapm_login_paths', 'wpapm');
            if (is_array($cached)) {
                $loginUrls = $cached;
            }
        }

        if ($loginUrls === null) {
            $loginUrls = [];
            foreach ($policies->all() as $policy) {
                $loginUrl = trim((string) (($policy['behavior']['login_url'] ?? '') ?: ''));
                if ($loginUrl !== '') {
                    $loginUrls[] = $loginUrl;
                }
            }
            if (function_exists('wp_cache_set')) {
                wp_cache_set('wpapm_login_paths', $loginUrls, 'wpapm', 300);
            }
        }

        foreach ($loginUrls as $loginUrl) {
            if (LoginUrl::requestPathMatches($requestPath, $loginUrl)) {
                return true;
            }
        }

        return false;
    }

    private function deny(array $policy, string $reason): void
    {
        /** @var AuditService $audit */
        $audit = $this->container->get(AuditService::class);
        $audit->log('policy_denied', [
            'policy_id' => $policy['id'],
            'result' => 'deny',
            'reason' => $reason,
        ]);

        status_header(403);
        nocache_headers();
        $message = __('You are not authorized to view this resource.', 'ncdlabs-site-access-policies');
        try {
            $appearance = $this->container->get(\WPAccessPolicyManager\Appearance\AppearanceService::class);
            $profiles = $appearance->listProfiles();
            $config = $profiles[0]['config'] ?? [];
            if (! empty($config['denied_text'])) {
                $message = (string) $config['denied_text'];
            }
        } catch (\Throwable) {
            // keep default
        }

        wp_die(
            esc_html($message),
            esc_html__('Access denied', 'ncdlabs-site-access-policies'),
            ['response' => 403]
        );
    }

    /**
     * Fail-closed HTML denial when no presentation policy is available.
     */
    private function denyGeneric(string $reason): void
    {
        /** @var AuditService $audit */
        $audit = $this->container->get(AuditService::class);
        $audit->log('policy_denied', [
            'policy_id' => null,
            'result' => 'deny',
            'reason' => $reason,
        ]);

        status_header(403);
        nocache_headers();
        wp_die(
            esc_html__('You are not authorized to view this resource.', 'ncdlabs-site-access-policies'),
            esc_html__('Access denied', 'ncdlabs-site-access-policies'),
            ['response' => 403]
        );
    }
}
