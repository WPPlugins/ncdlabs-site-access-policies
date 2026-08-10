<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Simulation;

/**
 * Immutable simulation input. Never contains plaintext passwords or secrets.
 *
 * @param list<string> $roles
 * @param list<string> $capabilities
 * @param list<int> $accessGroupIds
 * @param list<string> $satisfiedAuthMethods
 * @param array<string, string> $query
 * @param array<string, string> $headers
 * @param array<string, string> $cookies Advanced — cookie *names/values for evaluation only; no secret prompting
 */
final readonly class SimulationRequest
{
    /**
     * @param list<string> $roles
     * @param list<string> $capabilities
     * @param list<int> $accessGroupIds
     * @param list<string> $satisfiedAuthMethods
     * @param array<string, string> $query
     * @param array<string, string> $headers
     * @param array<string, string> $cookies
     */
    public function __construct(
        public string $hostname,
        public string $path,
        public string $method = 'GET',
        public bool $loggedIn = false,
        public ?int $wordpressUserId = null,
        public string $email = '',
        public string $emailDomain = '',
        public array $roles = [],
        public array $capabilities = [],
        public array $accessGroupIds = [],
        public bool $passwordSession = false,
        public bool $passkeySession = false,
        public ?int $sessionPolicyId = null,
        public array $satisfiedAuthMethods = [],
        public string $authenticationMethod = '',
        public string $ip = '',
        public array $query = [],
        public array $headers = [],
        public array $cookies = [],
        public bool $globalObserve = false,
        public bool $emailDomainOk = false,
        public bool $authorizedUserRecord = false,
        public string $scenarioId = '',
        public string $scenarioName = '',
    ) {
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function fromArray(array $input): self
    {
        $email = (string) ($input['email'] ?? '');
        $domain = (string) ($input['email_domain'] ?? '');
        if ($domain === '' && $email !== '' && str_contains($email, '@')) {
            $domain = \WPAccessPolicyManager\Support\EmailAddress::domain($email);
        }

        $roles = array_values(array_filter(array_map('strval', (array) ($input['roles'] ?? []))));
        $caps = array_values(array_filter(array_map('strval', (array) ($input['capabilities'] ?? []))));
        $groups = array_values(array_filter(array_map('intval', (array) ($input['access_group_ids'] ?? [])), static fn (int $id): bool => $id > 0));
        $satisfied = array_values(array_filter(array_map('strval', (array) ($input['satisfied_auth_methods'] ?? []))));

        $userId = isset($input['wordpress_user']) ? (int) $input['wordpress_user'] : (isset($input['wp_user_id']) ? (int) $input['wp_user_id'] : null);
        if ($userId !== null && $userId <= 0) {
            $userId = null;
        }

        $loggedIn = ! empty($input['logged_in']) || ($userId !== null && $userId > 0);
        $method = (string) ($input['authentication_method'] ?? $input['auth_method'] ?? '');

        $passwordSession = ! empty($input['password_session']) || ! empty($input['password_ok']) || $method === 'password';
        $passkeySession = ! empty($input['passkey_session']) || ! empty($input['passkey_ok']) || $method === 'passkey';

        if ($passwordSession && ! in_array('password', $satisfied, true)) {
            $satisfied[] = 'password';
        }
        if ($passkeySession && ! in_array('passkey', $satisfied, true)) {
            $satisfied[] = 'passkey';
        }

        $sessionPolicyId = isset($input['session_policy_id']) ? (int) $input['session_policy_id'] : null;
        if ($sessionPolicyId !== null && $sessionPolicyId <= 0) {
            $sessionPolicyId = null;
        }
        if (($passwordSession || $passkeySession) && $sessionPolicyId === null && isset($input['matched_policy_hint'])) {
            $sessionPolicyId = (int) $input['matched_policy_hint'];
        }

        $query = [];
        foreach ((array) ($input['query'] ?? []) as $k => $v) {
            if (is_string($k) && (is_string($v) || is_numeric($v))) {
                $query[$k] = (string) $v;
            }
        }
        $headers = [];
        foreach ((array) ($input['headers'] ?? []) as $k => $v) {
            if (is_string($k) && (is_string($v) || is_numeric($v))) {
                $headers[strtolower($k)] = (string) $v;
            }
        }
        $cookies = [];
        foreach ((array) ($input['cookies'] ?? []) as $k => $v) {
            if (is_string($k) && (is_string($v) || is_numeric($v))) {
                $cookies[$k] = (string) $v;
            }
        }

        return new self(
            (string) ($input['hostname'] ?? $input['host'] ?? 'example.com'),
            (string) ($input['path'] ?? '/'),
            strtoupper((string) ($input['method'] ?? $input['http_method'] ?? 'GET')),
            $loggedIn,
            $userId,
            $email,
            strtolower($domain),
            $roles,
            $caps,
            $groups,
            $passwordSession,
            $passkeySession,
            $sessionPolicyId,
            $satisfied,
            $method,
            (string) ($input['ip'] ?? $input['source_ip'] ?? ''),
            $query,
            $headers,
            $cookies,
            ! empty($input['global_observe']) || ! empty($input['observe_mode']),
            ! empty($input['email_domain_ok']),
            ! empty($input['authorized_user']),
            (string) ($input['scenario_id'] ?? ''),
            (string) ($input['scenario_name'] ?? ''),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $headers = $this->headers;
        foreach (array_keys($headers) as $key) {
            $lower = strtolower((string) $key);
            if (str_contains($lower, 'authorization') || str_contains($lower, 'cookie') || str_contains($lower, 'token')) {
                $headers[$key] = '[redacted]';
            }
        }
        $cookies = $this->cookies;
        foreach (array_keys($cookies) as $key) {
            $cookies[$key] = '[redacted]';
        }

        return [
            'hostname' => $this->hostname,
            'path' => $this->path,
            'method' => $this->method,
            'logged_in' => $this->loggedIn,
            'wp_user_id' => $this->wordpressUserId,
            'email' => $this->email,
            'email_domain' => $this->emailDomain,
            'roles' => $this->roles,
            'capabilities' => $this->capabilities,
            'access_group_ids' => $this->accessGroupIds,
            'password_session' => $this->passwordSession,
            'passkey_session' => $this->passkeySession,
            'session_policy_id' => $this->sessionPolicyId,
            'satisfied_auth_methods' => $this->satisfiedAuthMethods,
            'authentication_method' => $this->authenticationMethod,
            'ip' => $this->ip,
            'query' => $this->query,
            'headers' => $headers,
            'cookies' => $cookies,
            'global_observe' => $this->globalObserve,
            'email_domain_ok' => $this->emailDomainOk,
            'authorized_user' => $this->authorizedUserRecord,
            'scenario_id' => $this->scenarioId,
            'scenario_name' => $this->scenarioName,
        ];
    }
}
