<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Custom wp_wpapm_* tables; identifiers from TableNames only.

namespace WPAccessPolicyManager\Authorization;

use Closure;
use WPAccessPolicyManager\Application\Authorization\AuthorizationManager;
use WPAccessPolicyManager\Domain\Authentication\AuthenticatedIdentity;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethodId;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationMode;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRequirement;
use WPAccessPolicyManager\Domain\Decision\AuthenticationDecision;
use WPAccessPolicyManager\Domain\Decision\DecisionReasonCode;
use WPAccessPolicyManager\Domain\Request\AuthenticationState;
use WPAccessPolicyManager\Domain\Request\UserIdentity;
use WPAccessPolicyManager\Infrastructure\WordPress\WordPressRequestContextFactory;
use WPAccessPolicyManager\Support\TableNames;
use WPAccessPolicyManager\Support\EmailAddress;
use WPAccessPolicyManager\Support\TypedLists;

final class AuthorizationService
{
    /**
     * @param Closure(): AuthorizationManager $managerFactory Lazy to avoid circular DI with WordpressAuthorizationResolvers.
     */
    public function __construct(
        private readonly Closure $managerFactory,
        private readonly WordPressRequestContextFactory $requestContexts = new WordPressRequestContextFactory(),
    ) {
    }

    /**
     * @param array<string, mixed> $policy
     * @param array<string, mixed> $context Legacy challenge context (wp_user_id, password_ok, passkey_ok, auth_method).
     * @return array{allowed: bool, reason: string, trace?: mixed}
     */
    public function authorize(array $policy, array $context, bool $trace = false): array
    {
        $manager = ($this->managerFactory)();
        $decision = $manager->evaluate(
            $this->requirementFromPolicy($policy),
            $this->authenticationFromContext($context),
            $this->requestContextFromAuthContext($context),
        );

        $result = [
            'allowed' => $decision->authorized,
            'reason' => $decision->detail !== ''
                ? $decision->detail
                : ($decision->authorized ? 'authorized' : 'denied'),
        ];

        if ($trace) {
            $result['trace'] = $decision->diagnostics;
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $policy
     */
    private function requirementFromPolicy(array $policy): AuthorizationRequirement
    {
        $authz = is_array($policy['authz'] ?? null) ? $policy['authz'] : [];
        $tree = is_array($authz['tree'] ?? null) ? $authz['tree'] : ['op' => 'and', 'children' => []];

        return new AuthorizationRequirement(
            (int) ($authz['version'] ?? AuthzTree::VERSION),
            $tree,
            AuthorizationMode::fromPersisted((string) ($authz['mode'] ?? 'default_deny')),
            $this->intList($authz['users'] ?? []),
            $this->stringList($authz['roles'] ?? []),
            $this->stringList($authz['capabilities'] ?? []),
            $this->intList($authz['access_groups'] ?? []),
            $this->stringList($authz['email_domains'] ?? []),
            $this->intList($authz['allow_users'] ?? []),
            $this->intList($authz['deny_users'] ?? []),
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    private function authenticationFromContext(array $context): AuthenticationDecision
    {
        $passwordOk = ! empty($context['password_ok']);
        $passkeyOk = ! empty($context['passkey_ok']);
        $userId = isset($context['wp_user_id']) ? (int) $context['wp_user_id'] : 0;
        $authMethod = (string) ($context['auth_method'] ?? '');
        $method = AuthenticationMethodId::tryFromPersisted($authMethod)
            ?? ($passwordOk ? AuthenticationMethodId::Password : ($passkeyOk ? AuthenticationMethodId::Passkey : AuthenticationMethodId::WordpressLogin));

        $identity = null;
        if ($userId > 0) {
            $email = '';
            $domain = '';
            if (function_exists('get_userdata')) {
                $wpUser = get_userdata($userId);
                if ($wpUser) {
                    $email = (string) $wpUser->user_email;
                    $at = strrpos($email, '@');
                    $domain = $at !== false ? substr($email, $at + 1) : '';
                }
            }
            $identity = new AuthenticatedIdentity(
                $userId,
                'challenge',
                $method,
                $email,
                $domain,
                true,
                false,
            );
        } elseif ($passwordOk || $passkeyOk) {
            $identity = AuthenticatedIdentity::credentialPossession(
                $passwordOk ? AuthenticationMethodId::Password : AuthenticationMethodId::Passkey
            );
        }

        $satisfied = $passwordOk || $passkeyOk || $userId > 0;

        return new AuthenticationDecision(
            $satisfied
                ? \WPAccessPolicyManager\Domain\Authentication\AuthenticationDecisionStatus::Satisfied
                : \WPAccessPolicyManager\Domain\Authentication\AuthenticationDecisionStatus::ChallengeRequired,
            true,
            $satisfied,
            \WPAccessPolicyManager\Domain\Authentication\AuthenticationLogic::Any,
            [$method],
            $satisfied ? [$method] : [],
            $satisfied ? [] : [$method],
            [],
            false,
            ! $satisfied,
            false,
            false,
            $satisfied ? DecisionReasonCode::AuthenticationSatisfied : DecisionReasonCode::AuthenticationRequired,
            $satisfied
                ? \WPAccessPolicyManager\Domain\Authentication\AuthenticationReasonCode::AuthenticationSatisfied
                : \WPAccessPolicyManager\Domain\Authentication\AuthenticationReasonCode::AuthenticationRequired,
            $identity,
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    private function requestContextFromAuthContext(array $context): \WPAccessPolicyManager\Domain\Request\RequestContext
    {
        $passwordOk = ! empty($context['password_ok']);
        $passkeyOk = ! empty($context['passkey_ok']);
        $userId = isset($context['wp_user_id']) ? (int) $context['wp_user_id'] : 0;
        $authMethod = (string) ($context['auth_method'] ?? '');

        $satisfied = [];
        if ($passwordOk) {
            $satisfied[] = 'password';
        }
        if ($passkeyOk) {
            $satisfied[] = 'passkey';
        }
        if ($authMethod !== '' && ! in_array($authMethod, $satisfied, true)) {
            $satisfied[] = $authMethod;
        }

        $user = UserIdentity::guest();
        if ($userId > 0) {
            $email = '';
            $domain = '';
            $roles = [];
            $caps = [];
            if (function_exists('get_userdata')) {
                $wpUser = get_userdata($userId);
                if ($wpUser) {
                    $email = (string) $wpUser->user_email;
                    $at = strrpos($email, '@');
                    $domain = $at !== false ? substr($email, $at + 1) : '';
                    $roles = array_values(array_map('strval', (array) $wpUser->roles));
                    $caps = array_keys(array_filter((array) $wpUser->allcaps));
                }
            }
            $user = new UserIdentity(true, $userId, $email, $domain, $roles, $caps);
        }

        return $this->requestContexts->fromNormalized(
            'localhost',
            '/',
            'GET',
            $user,
            authentication: new AuthenticationState(
                false,
                null,
                '',
                $satisfied,
                $passwordOk,
                $passkeyOk,
                false,
            ),
        );
    }

    /** @param mixed $values @return list<int> */
    private function intList(mixed $values): array
    {
        return TypedLists::positiveInts($values);
    }

    /** @param mixed $values @return list<string> */
    private function stringList(mixed $values): array
    {
        return TypedLists::nonEmptyStrings($values);
    }

    public function authorizeUser(int $userId, array $opts = []): void
    {
        global $wpdb;
        $table = TableNames::authorizedUsers();
        $existing = $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE wp_user_id = %d', $table, $userId));
        $now = current_time('mysql', true);
        $data = [
            'status' => 'authorized',
            'explicitly_denied' => 0,
            'expires_at' => $opts['expires_at'] ?? null,
            'updated_at' => $now,
        ];

        if ($existing) {
            if ($wpdb->update($table, $data, ['wp_user_id' => $userId], ['%s', '%d', '%s', '%s'], ['%d']) === false) {
                throw new \RuntimeException(__('Could not authorize the WordPress user.', 'ncdlabs-site-access-policies'));
            }
        } else {
            if ($wpdb->insert($table, array_merge($data, [
                'wp_user_id' => $userId,
                'created_at' => $now,
            ]), ['%s', '%d', '%s', '%s', '%d', '%s']) === false) {
                throw new \RuntimeException(__('Could not authorize the WordPress user.', 'ncdlabs-site-access-policies'));
            }
        }
    }

    /** @param list<int> $userIds */
    public function authorizeUsers(array $userIds): int
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn (int $id): bool => $id > 0)));
        if ($userIds === []) {
            return 0;
        }

        global $wpdb;
        $now = current_time('mysql', true);
        $values = [];
        $args = [TableNames::authorizedUsers()];
        foreach ($userIds as $userId) {
            $values[] = "(%d, 'authorized', 0, NULL, %s, %s)";
            $args[] = $userId;
            $args[] = $now;
            $args[] = $now;
        }

        $sql = 'INSERT INTO %i (wp_user_id, status, explicitly_denied, expires_at, created_at, updated_at) VALUES '
            . implode(', ', $values)
            . ' ON DUPLICATE KEY UPDATE status = VALUES(status), explicitly_denied = 0, expires_at = NULL, updated_at = VALUES(updated_at)';
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Every interpolated fragment is a fixed placeholder tuple; all values and the table identifier are passed to prepare().
        if ($wpdb->query($wpdb->prepare($sql, ...$args)) === false) {
            throw new \RuntimeException(__('Could not authorize the selected WordPress users.', 'ncdlabs-site-access-policies'));
        }

        return count($userIds);
    }

    public function revokeUser(int $userId): void
    {
        global $wpdb;
        if ($wpdb->update(
            TableNames::authorizedUsers(),
            ['status' => 'revoked', 'updated_at' => current_time('mysql', true)],
            ['wp_user_id' => $userId],
            ['%s', '%s'],
            ['%d']
        ) === false) {
            throw new \RuntimeException(__('Could not revoke the WordPress user.', 'ncdlabs-site-access-policies'));
        }
    }

    public function denyUser(int $userId): void
    {
        global $wpdb;
        $table = TableNames::authorizedUsers();
        $now = current_time('mysql', true);
        $existing = $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE wp_user_id = %d', $table, $userId));
        $data = [
            'status' => 'denied',
            'explicitly_denied' => 1,
            'updated_at' => $now,
        ];
        if ($existing) {
            if ($wpdb->update($table, $data, ['wp_user_id' => $userId], ['%s', '%d', '%s'], ['%d']) === false) {
                throw new \RuntimeException(__('Could not deny the WordPress user.', 'ncdlabs-site-access-policies'));
            }
        } else {
            if ($wpdb->insert($table, array_merge($data, ['wp_user_id' => $userId, 'created_at' => $now]), ['%s', '%d', '%s', '%d', '%s']) === false) {
                throw new \RuntimeException(__('Could not deny the WordPress user.', 'ncdlabs-site-access-policies'));
            }
        }
    }

    public function listAuthorizedUsers(): array
    {
        global $wpdb;
        $table = TableNames::authorizedUsers();
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE status <> 'revoked' ORDER BY updated_at DESC",
                $table
            ),
            ARRAY_A
        );

        return array_map(static function (array $row): array {
            $user = get_userdata((int) $row['wp_user_id']);

            return [
                'id' => (int) $row['id'],
                'wp_user_id' => (int) $row['wp_user_id'],
                'login' => $user ? $user->user_login : '',
                'email' => $user ? $user->user_email : '',
                'display_name' => $user ? $user->display_name : '',
                'status' => $row['status'],
                'explicitly_denied' => (bool) $row['explicitly_denied'],
                'expires_at' => $row['expires_at'],
                'last_access_at' => $row['last_access_at'],
            ];
        }, $rows ?: []);
    }

    /**
     * Directory of WordPress users for policy / setup multiselect UIs.
     *
     * @return list<array{id: int, login: string, display_name: string, email: string}>
     */
    public function listSiteUsers(int $limit = 500): array
    {
        $limit = max(1, min(2000, $limit));
        $users = get_users([
            'orderby' => 'display_name',
            'order' => 'ASC',
            'number' => $limit,
            'fields' => ['ID', 'user_login', 'display_name', 'user_email'],
        ]);

        return array_values(array_map(static function ($user): array {
            return [
                'id' => (int) $user->ID,
                'login' => (string) $user->user_login,
                'display_name' => (string) $user->display_name,
                'email' => (string) $user->user_email,
            ];
        }, $users));
    }

    public function isUserExplicitlyDenied(int $userId): bool
    {
        return $this->isExplicitlyDenied($userId);
    }

    public function isUserAuthorizedRecord(int $userId): bool
    {
        return $this->isAuthorizedUser($userId);
    }

    private function isAuthorizedUser(int $userId): bool
    {
        global $wpdb;
        $table = TableNames::authorizedUsers();
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM %i WHERE wp_user_id = %d AND status = 'authorized' AND explicitly_denied = 0",
            $table,
            $userId
        ), ARRAY_A);

        if (! $row) {
            return false;
        }

        if (! empty($row['expires_at']) && strtotime((string) $row['expires_at']) < time()) {
            return false;
        }

        return true;
    }

    private function isExplicitlyDenied(int $userId): bool
    {
        global $wpdb;
        $table = TableNames::authorizedUsers();

        return (bool) $wpdb->get_var($wpdb->prepare(
            'SELECT id FROM %i WHERE wp_user_id = %d AND explicitly_denied = 1',
            $table,
            $userId
        ));
    }
}
