<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Auth;

use WPAccessPolicyManager\Audit\AuditService;
use WPAccessPolicyManager\Authorization\AuthorizationService;
use WPAccessPolicyManager\Authorization\VerifiedEmailService;
use WPAccessPolicyManager\Enterprise\IdentityProviderRegistry;
use WPAccessPolicyManager\Notifications\NotificationService;
use WPAccessPolicyManager\Policy\PolicyRepository;
use WPAccessPolicyManager\Recovery\RecoveryService;
use WPAccessPolicyManager\Session\SessionService;
use WPAccessPolicyManager\Support\FeatureUnavailableException;
use WPAccessPolicyManager\Support\RequestVars;
use WPAccessPolicyManager\Support\SafeRedirect;
use WPAccessPolicyManager\Support\TransientRateLimiter;

/**
 * Shared challenge authentication prelude used by REST and Enforcement.
 *
 * @phpstan-type AuthResult array{
 *   status: int,
 *   body: array<string, mixed>,
 *   redirect?: string|null,
 *   exit?: bool
 * }
 */
final class ChallengeAuthenticationService
{
    public function __construct(
        private readonly PolicyRepository $policies,
        private readonly PasswordService $passwords,
        private readonly PasskeyService $passkeys,
        private readonly AuthorizationService $authorization,
        private readonly SessionService $sessions,
        private readonly AuditService $audit,
        private readonly NotificationService $notifications,
        private readonly RecoveryService $recovery,
        private readonly VerifiedEmailService $verifiedEmail,
        private readonly IdentityProviderRegistry $identityProviders,
        private readonly AuthModeTracker $authMode,
        private readonly SafeRedirect $safeRedirect,
        private readonly TransientRateLimiter $limiter = new TransientRateLimiter(),
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findActivePolicy(int $policyId): ?array
    {
        if ($policyId <= 0) {
            return null;
        }
        $policy = $this->policies->find($policyId);
        if ($policy === null) {
            return null;
        }
        $status = (string) ($policy['status'] ?? '');
        if (! in_array($status, ['enabled', 'observe-only', 'scheduled'], true)) {
            return null;
        }
        if ($status === 'scheduled') {
            $now = time();
            if (! empty($policy['starts_at'])) {
                $start = strtotime((string) $policy['starts_at'] . ' UTC') ?: strtotime((string) $policy['starts_at']);
                if ($start !== false && $start > $now) {
                    return null;
                }
            }
            if (! empty($policy['ends_at'])) {
                $end = strtotime((string) $policy['ends_at'] . ' UTC') ?: strtotime((string) $policy['ends_at']);
                if ($end !== false && $end < $now) {
                    return null;
                }
            }
        }

        return $policy;
    }

    /**
     * @param list<string> $aliases
     */
    public function methodAllowed(array $policy, string $method, array $aliases = []): bool
    {
        $methods = is_array($policy['auth_methods'] ?? null) ? $policy['auth_methods'] : [];
        if ($methods === []) {
            return true;
        }
        if (in_array($method, $methods, true)) {
            return true;
        }
        foreach ($aliases as $alias) {
            if (in_array($alias, $methods, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $context
     * @return array{allowed: bool, reason: string}
     */
    public function authorizePolicy(array $policy, array $context): array
    {
        /** @var array{allowed: bool, reason: string} $result */
        $result = $this->authorization->authorize($policy, $context);

        return $result;
    }

    /**
     * @param array<string, mixed> $params
     * @return AuthResult
     */
    public function authenticatePassword(array $params): array
    {
        $password = (string) ($params['password'] ?? '');
        $policyId = isset($params['policy_id']) ? (int) $params['policy_id'] : 0;

        $ip = RequestVars::server('REMOTE_ADDR', 'unknown');
        $key = TransientRateLimiter::authKey((string) $ip, (string) $policyId);
        $attempts = $this->limiter->attempts($key);
        if ($this->limiter->isLimited($key, 10)) {
            $this->notifications->notify('lockout_threshold', [
                'channel' => 'password',
                'policy_id' => $policyId,
                'attempts' => $attempts,
            ]);

            return ['status' => 429, 'body' => ['message' => __('Too many attempts. Try again later.', 'ncdlabs-site-access-policies')]];
        }

        $fail = function (string $auditReason, ?int $forPolicy = null) use ($key, $policyId): array {
            $this->audit->log('failed_authentication', [
                'result' => 'fail',
                'reason' => $auditReason,
                'policy_id' => $forPolicy ?? $policyId,
                'severity' => 'warning',
            ]);
            $this->limiter->hit($key);

            return ['status' => 401, 'body' => ['message' => __('Invalid password', 'ncdlabs-site-access-policies')]];
        };

        if ($policyId <= 0 || $password === '') {
            return $fail('missing_policy_or_password', null);
        }

        $policy = $this->findActivePolicy($policyId);
        if ($policy === null) {
            return $fail('invalid_policy', $policyId);
        }

        if (! $this->methodAllowed($policy, 'password')) {
            return $fail('password_not_allowed', $policyId);
        }

        $match = $this->passwords->verify($password, $policyId);
        if (! $match) {
            return $fail('invalid_password', $policyId);
        }

        $authz = $this->authorizePolicy($policy, [
            'auth_method' => 'password',
            'password_ok' => true,
        ]);
        if (! $authz['allowed']) {
            $this->audit->log('failed_authorization', [
                'result' => 'fail',
                'reason' => $authz['reason'],
                'policy_id' => $policyId,
                'severity' => 'warning',
            ]);
            $this->limiter->hit($key);

            return [
                'status' => 403,
                'body' => ['message' => __('You are not authorized to access this resource.', 'ncdlabs-site-access-policies')],
            ];
        }

        $this->limiter->clear($key);

        return [
            'status' => 200,
            'body' => $this->completeCredentialAuth($policy, 'password', [
                'credential_id' => (string) $match['id'],
            ], $params),
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @return AuthResult
     */
    public function passkeyOptions(array $params): array
    {
        $policyId = isset($params['policy_id']) ? (int) $params['policy_id'] : 0;
        if ($policyId <= 0) {
            return ['status' => 400, 'body' => ['message' => __('Invalid request', 'ncdlabs-site-access-policies')]];
        }

        $policy = $this->findActivePolicy($policyId);
        if ($policy === null) {
            return ['status' => 400, 'body' => ['message' => __('Invalid request', 'ncdlabs-site-access-policies')]];
        }

        if (! $this->methodAllowed($policy, 'passkey')) {
            return ['status' => 400, 'body' => ['message' => __('Passkey authentication is not enabled for this policy', 'ncdlabs-site-access-policies')]];
        }

        if (! $this->passkeys->isAvailable()) {
            return ['status' => 400, 'body' => ['message' => __('Passkeys require HTTPS', 'ncdlabs-site-access-policies')]];
        }

        try {
            return [
                'status' => 200,
                'body' => $this->passkeys->createAuthenticationOptions($policyId),
            ];
        } catch (\Throwable $e) {
            if ($e instanceof FeatureUnavailableException) {
                throw $e;
            }

            return ['status' => 400, 'body' => ['message' => $e->getMessage()]];
        }
    }

    /**
     * @param array<string, mixed> $params
     * @return AuthResult
     */
    public function authenticatePasskey(array $params): array
    {
        $policyId = isset($params['policy_id']) ? (int) $params['policy_id'] : 0;
        $challengeKey = (string) ($params['challenge_key'] ?? '');
        $credential = $params['credential'] ?? null;

        $ip = RequestVars::server('REMOTE_ADDR', 'unknown');
        $key = TransientRateLimiter::authKey((string) $ip, 'pk|' . $policyId);
        $attempts = $this->limiter->attempts($key);
        if ($this->limiter->isLimited($key, 10)) {
            $this->notifications->notify('lockout_threshold', [
                'channel' => 'passkey',
                'policy_id' => $policyId,
                'attempts' => $attempts,
            ]);

            return ['status' => 429, 'body' => ['message' => __('Too many attempts. Try again later.', 'ncdlabs-site-access-policies')]];
        }

        $fail = function (?string $auditReason = null) use ($key, $policyId): array {
            if ($auditReason !== null) {
                $this->audit->log('failed_authentication', [
                    'result' => 'fail',
                    'reason' => $auditReason,
                    'policy_id' => $policyId,
                    'severity' => 'warning',
                ]);
            }
            $this->limiter->hit($key);

            return ['status' => 401, 'body' => ['message' => __('Authentication failed', 'ncdlabs-site-access-policies')]];
        };

        if ($policyId <= 0 || $challengeKey === '' || ! is_array($credential)) {
            return $fail();
        }

        $policy = $this->findActivePolicy($policyId);
        if ($policy === null || ! $this->methodAllowed($policy, 'passkey')) {
            return $fail();
        }

        $match = $this->passkeys->verifyAssertion($challengeKey, $credential);
        if (! $match) {
            return $fail('invalid_passkey');
        }

        $challengePolicyId = isset($match['policy_id']) ? (int) $match['policy_id'] : 0;
        if ($challengePolicyId > 0 && $challengePolicyId !== $policyId) {
            return $fail('passkey_policy_mismatch');
        }

        $authz = $this->authorizePolicy($policy, [
            'auth_method' => 'passkey',
            'passkey_ok' => true,
            'wp_user_id' => $match['wp_user_id'] ?? null,
        ]);
        if (! $authz['allowed']) {
            $this->audit->log('failed_authorization', [
                'result' => 'fail',
                'reason' => $authz['reason'],
                'policy_id' => $policyId,
                'severity' => 'warning',
            ]);
            $this->limiter->hit($key);

            return [
                'status' => 403,
                'body' => ['message' => __('You are not authorized to access this resource.', 'ncdlabs-site-access-policies')],
            ];
        }

        $this->limiter->clear($key);

        return [
            'status' => 200,
            'body' => $this->completeCredentialAuth($policy, 'passkey', [
                'credential_id' => (string) $match['id'],
                'wp_user_id' => $match['wp_user_id'] ?? null,
            ], $params),
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @return AuthResult
     */
    public function authenticateRecovery(array $params, string $via = 'challenge'): array
    {
        $code = (string) ($params['code'] ?? '');
        $consumed = $this->consumeRecoveryCode($code, $via);
        if ($consumed['status'] === 'rate_limited') {
            return ['status' => 429, 'body' => ['message' => __('Too many recovery attempts.', 'ncdlabs-site-access-policies')]];
        }
        if ($consumed['status'] !== 'ok') {
            return ['status' => 401, 'body' => ['message' => __('Invalid recovery code', 'ncdlabs-site-access-policies')]];
        }

        $return = $this->safeRedirect->sanitize(
            isset($params['return_url']) ? (string) $params['return_url'] : null
        );

        return ['status' => 200, 'body' => ['ok' => true, 'return_url' => $return]];
    }

    /**
     * @return array{status: 'ok'|'invalid'|'rate_limited'}
     */
    public function consumeRecoveryCode(string $code, string $via = 'challenge'): array
    {
        $ip = RequestVars::server('REMOTE_ADDR', 'unknown');
        $rlKey = TransientRateLimiter::recoveryKey((string) $ip);
        $attempts = $this->limiter->attempts($rlKey);
        if ($this->limiter->isLimited($rlKey, 5)) {
            $this->audit->log('recovery_rate_limited', [
                'result' => 'fail',
                'severity' => 'warning',
                'reason' => __('Too many recovery attempts', 'ncdlabs-site-access-policies'),
            ]);
            $this->notifications->notify('lockout_threshold', [
                'channel' => 'recovery',
                'attempts' => $attempts,
            ]);

            return ['status' => 'rate_limited'];
        }

        if ($code === '' || $code === '1' || ! $this->recovery->consumeCode($code)) {
            $this->limiter->hit($rlKey);

            return ['status' => 'invalid'];
        }

        $this->limiter->clear($rlKey);
        $this->sessions->create([
            'policy_id' => null,
            'session_type' => 'recovery',
            'auth_method' => 'recovery_code',
            'ttl' => 900,
            'idle_timeout' => 900,
        ]);
        $this->audit->log('recovery_used', [
            'result' => 'ok',
            'severity' => 'warning',
            'reason' => __('Recovery code consumed', 'ncdlabs-site-access-policies'),
        ]);
        $this->notifications->notify('recovery_used', ['via' => $via]);

        return ['status' => 'ok'];
    }

    /**
     * @param array<string, mixed> $params
     * @return AuthResult
     */
    public function requestEmailVerification(array $params): array
    {
        $policyId = (int) ($params['policy_id'] ?? 0);
        $ip = RequestVars::server('REMOTE_ADDR', 'unknown');
        $rlKey = TransientRateLimiter::authKey((string) $ip, 'email|' . $policyId);
        if ($this->limiter->isLimited($rlKey, 10)) {
            return ['status' => 429, 'body' => ['message' => __('Too many attempts. Try again later.', 'ncdlabs-site-access-policies')]];
        }
        $this->limiter->hit($rlKey);

        try {
            return [
                'status' => 200,
                'body' => $this->verifiedEmail->requestVerification((string) ($params['email'] ?? ''), $policyId),
            ];
        } catch (\Throwable $e) {
            return ['status' => 400, 'body' => ['message' => $e->getMessage()]];
        }
    }

    /**
     * Completes verified-email challenge (REST or query-param).
     *
     * @return array{status: int, body: array<string, mixed>}
     */
    public function confirmVerifiedEmail(string $token): array
    {
        try {
            $completed = $this->verifiedEmail->complete($token);
            $policyId = (int) ($completed['policy_id'] ?? 0);
            $policy = $this->findActivePolicy($policyId);
            if ($policy === null) {
                throw new \RuntimeException(__('Invalid policy for verified email.', 'ncdlabs-site-access-policies'));
            }

            if (! $this->methodAllowed($policy, 'verified_email', ['email'])) {
                throw new \RuntimeException(__('Verified email is not enabled for this policy.', 'ncdlabs-site-access-policies'));
            }

            $authz = $this->authorizePolicy($policy, [
                'auth_method' => 'verified_email',
                'wp_user_id' => $completed['wp_user_id'] ?? null,
            ]);
            if (! $authz['allowed']) {
                throw new \RuntimeException(__('Not authorized for this policy.', 'ncdlabs-site-access-policies'));
            }

            $body = $this->completeCredentialAuth($policy, 'verified_email', [
                'session_type' => 'email',
                'wp_user_id' => $completed['wp_user_id'] ?? null,
            ], []);

            return ['status' => 200, 'body' => $body + $completed];
        } catch (\Throwable $e) {
            return ['status' => 400, 'body' => ['message' => $e->getMessage()]];
        }
    }

    /**
     * Soft confirm for Enforcement query-param (bool outcome).
     */
    public function tryConfirmVerifiedEmail(string $token): bool
    {
        $result = $this->confirmVerifiedEmail($token);

        return ($result['status'] ?? 400) === 200;
    }

    /**
     * @return AuthResult
     */
    public function startIdp(int $policyId, string $return): array
    {
        $ip = RequestVars::server('REMOTE_ADDR', 'unknown');
        $rlKey = TransientRateLimiter::authKey((string) $ip, 'idp|' . $policyId);
        if ($this->limiter->isLimited($rlKey, 20)) {
            return ['status' => 429, 'body' => ['message' => __('Too many attempts. Try again later.', 'ncdlabs-site-access-policies')]];
        }
        $this->limiter->hit($rlKey);

        $policy = $this->findActivePolicy($policyId);
        if ($policy === null) {
            return ['status' => 404, 'body' => ['message' => __('Policy not found.', 'ncdlabs-site-access-policies')]];
        }
        if (! $this->methodAllowed($policy, 'idp', ['sso', 'oidc', 'saml'])) {
            return ['status' => 400, 'body' => ['message' => __('Identity Provider is not enabled for this policy.', 'ncdlabs-site-access-policies')]];
        }

        try {
            $safeReturn = $this->safeRedirect->sanitize($return);
            $url = $this->identityProviders->startLogin($policyId, $safeReturn);

            return ['status' => 302, 'body' => [], 'redirect' => $url, 'exit' => true];
        } catch (\Throwable $e) {
            return ['status' => 400, 'body' => ['message' => $e->getMessage()]];
        }
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $json
     * @return AuthResult
     */
    public function completeIdp(array $query, array $json): array
    {
        try {
            $result = $this->identityProviders->handleCallback($query, $json);
            $policyId = (int) ($result['policy_id'] ?? 0);
            $policy = $this->findActivePolicy($policyId);
            if ($policy === null) {
                throw new \RuntimeException(__('Invalid policy for IdP authentication.', 'ncdlabs-site-access-policies'));
            }

            $authMethod = (string) ($result['auth_method'] ?? 'oidc');
            $methods = is_array($policy['auth_methods'] ?? null) ? $policy['auth_methods'] : [];
            $idpAllowed = $methods === []
                || in_array('idp', $methods, true)
                || in_array($authMethod, $methods, true)
                || ($authMethod === 'oidc' && in_array('oidc', $methods, true))
                || ($authMethod === 'saml' && in_array('saml', $methods, true));
            if (! $idpAllowed) {
                throw new \RuntimeException(__('Identity Provider authentication is not enabled for this policy.', 'ncdlabs-site-access-policies'));
            }

            $authz = $this->authorizePolicy($policy, [
                'auth_method' => $authMethod,
                'wp_user_id' => $result['wp_user_id'] ?? null,
            ]);
            if (! $authz['allowed']) {
                throw new \RuntimeException(__('Not authorized for this policy.', 'ncdlabs-site-access-policies'));
            }

            $trackerMethod = in_array('idp', $methods, true) ? 'idp' : $authMethod;
            $body = $this->completeCredentialAuth($policy, $trackerMethod, [
                'session_type' => 'idp',
                'auth_method' => $authMethod,
                'wp_user_id' => $result['wp_user_id'] ?? null,
            ], []);
            $return = $this->safeRedirect->sanitize($result['return_url'] ?? null);
            if (! empty($body['partial'])) {
                return [
                    'status' => 200,
                    'body' => $body,
                    'redirect' => $return,
                ];
            }

            return ['status' => 302, 'body' => $body, 'redirect' => $return, 'exit' => true];
        } catch (\Throwable $e) {
            $this->audit->log('failed_authentication', [
                'result' => 'fail',
                'reason' => $e->getMessage(),
                'auth_method' => 'idp',
                'severity' => 'warning',
            ]);
            $this->notifications->notify('administrator_lockout_risk', [
                'reason' => $e->getMessage(),
            ]);

            return ['status' => 401, 'body' => ['message' => $e->getMessage()]];
        }
    }

    /**
     * Sync passively satisfied methods (e.g. WordPress login) into the ALL tracker,
     * then record $method and create a full plugin session only when complete.
     *
     * @param array<string, mixed> $sessionExtra
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function completeCredentialAuth(array $policy, string $method, array $sessionExtra, array $params): array
    {
        $policyId = (int) $policy['id'];
        $methods = is_array($policy['auth_methods'] ?? null) ? array_map('strval', $policy['auth_methods']) : [];
        $authMode = (string) ($policy['auth_mode'] ?? 'any');
        if ($authMode === 'one') {
            $authMode = 'any';
        }

        $this->syncPassiveMethods($policy);

        if ($authMode === 'all' && $methods !== []) {
            $progress = $this->authMode->record($policyId, $method, $methods);
            if (! $progress['complete']) {
                $this->audit->log('partial_authentication', [
                    'result' => 'ok',
                    'policy_id' => $policyId,
                    'auth_method' => $method,
                    'metadata' => ['satisfied' => $progress['satisfied']],
                ]);

                return [
                    'ok' => true,
                    'partial' => true,
                    'satisfied' => $progress['satisfied'],
                    'required' => $methods,
                ];
            }
            $this->authMode->clear($policyId);
        }

        $sessionType = (string) ($sessionExtra['session_type'] ?? 'credential');
        unset($sessionExtra['session_type']);
        $authMethod = (string) ($sessionExtra['auth_method'] ?? $method);
        unset($sessionExtra['auth_method']);

        $this->sessions->create(array_merge([
            'policy_id' => $policyId,
            'session_type' => $sessionType,
            'auth_method' => $authMethod,
            'ttl' => (int) ($policy['behavior']['session_duration'] ?? 86400),
            'idle_timeout' => (int) ($policy['behavior']['idle_timeout'] ?? 3600),
            'max_sessions' => (int) ($policy['behavior']['max_sessions'] ?? 0),
        ], $sessionExtra));
        $this->audit->log('successful_authentication', [
            'result' => 'ok',
            'policy_id' => $policyId,
            'auth_method' => $authMethod,
            'credential_id' => $sessionExtra['credential_id'] ?? null,
        ]);

        return [
            'ok' => true,
            'partial' => false,
            'return_url' => $this->safeRedirect->sanitize(
                isset($params['return_url']) ? (string) $params['return_url'] : null
            ),
        ];
    }

    /**
     * Record WordPress login into auth_mode=all progress when the visitor is logged in.
     *
     * @param array<string, mixed> $policy
     * @return array<string, mixed>|null
     */
    public function acknowledgeWordpressLogin(array $policy): ?array
    {
        $methods = is_array($policy['auth_methods'] ?? null) ? array_map('strval', $policy['auth_methods']) : [];
        $authMode = (string) ($policy['auth_mode'] ?? 'any');
        if ($authMode === 'one') {
            $authMode = 'any';
        }
        if ($authMode !== 'all' || ! in_array('wordpress_login', $methods, true)) {
            return null;
        }
        if (! is_user_logged_in() || get_current_user_id() <= 0) {
            return null;
        }

        return $this->completeCredentialAuth($policy, 'wordpress_login', [
            'session_type' => 'wordpress',
            'wp_user_id' => get_current_user_id(),
        ], []);
    }

    /**
     * @param array<string, mixed> $policy
     */
    public function syncPassiveMethods(array $policy): void
    {
        $methods = is_array($policy['auth_methods'] ?? null) ? array_map('strval', $policy['auth_methods']) : [];
        $authMode = (string) ($policy['auth_mode'] ?? 'any');
        if ($authMode === 'one') {
            $authMode = 'any';
        }
        if ($authMode !== 'all' || $methods === []) {
            return;
        }

        $policyId = (int) ($policy['id'] ?? 0);
        if ($policyId <= 0) {
            return;
        }

        $satisfied = $this->authMode->satisfied($policyId, $methods);
        if (
            in_array('wordpress_login', $methods, true)
            && ! in_array('wordpress_login', $satisfied, true)
            && is_user_logged_in()
            && get_current_user_id() > 0
        ) {
            $this->authMode->record($policyId, 'wordpress_login', $methods);
        }
    }
}
