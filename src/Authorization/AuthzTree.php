<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Authorization;

/**
 * Boolean authorization trees (AND / OR / NOT + predicate leaves).
 *
 * @phpstan-type AuthzNode array{op: string, children?: list<array<string, mixed>>, type?: string, params?: array<string, mixed>}
 */
final class AuthzTree
{
    public const VERSION = 2;
    public const MAX_DEPTH = 6;
    public const MAX_NODES = 40;

    public const PRED_ALLOW_ALL = 'allow_all';
    public const PRED_ANY_LOGGED_IN = 'any_logged_in';
    public const PRED_USER_IDS = 'user_ids';
    public const PRED_ROLES = 'roles';
    public const PRED_CAPABILITIES = 'capabilities';
    public const PRED_ACCESS_GROUPS = 'access_group_ids';
    public const PRED_EMAIL_DOMAIN = 'email_domain';
    public const PRED_PASSWORD_HOLDER = 'password_holder';
    public const PRED_PASSKEY_HOLDER = 'passkey_holder';
    public const PRED_AUTHORIZED_USER = 'authorized_user_record';

    /** @var list<string> */
    public const IDENTITY_PREDS = [
        self::PRED_ANY_LOGGED_IN,
        self::PRED_USER_IDS,
        self::PRED_ROLES,
        self::PRED_CAPABILITIES,
        self::PRED_ACCESS_GROUPS,
        self::PRED_EMAIL_DOMAIN,
        self::PRED_AUTHORIZED_USER,
    ];

    /**
     * True when the tree requires a WordPress user identity (not just password/passkey).
     *
     * @param array<string, mixed> $tree
     */
    public static function requiresWordpressIdentity(array $tree): bool
    {
        return (bool) array_intersect(self::collectPredTypes($tree), self::IDENTITY_PREDS);
    }

    /**
     * Ensure wordpress_login is present when authorization needs a WP user.
     * Prevents password-only challenges on “logged-in users” policies.
     *
     * @param list<string>|array<int, mixed> $authMethods
     * @param array<string, mixed> $authz
     * @return list<string>
     */
    public static function ensureAuthMethodsForIdentity(array $authMethods, array $authz): array
    {
        $methods = [];
        foreach ($authMethods as $method) {
            if (! is_string($method) && ! is_numeric($method)) {
                continue;
            }
            $m = strtolower(trim((string) $method));
            if ($m !== '' && ! in_array($m, $methods, true)) {
                $methods[] = $m;
            }
        }

        $normalized = self::normalizeAuthz($authz);
        $tree = is_array($normalized['tree'] ?? null) ? $normalized['tree'] : self::pred(self::PRED_ALLOW_ALL);
        if (! self::requiresWordpressIdentity($tree)) {
            return $methods;
        }

        if (
            ! in_array('wordpress_login', $methods, true)
            && ! in_array('idp', $methods, true)
            && ! in_array('oidc', $methods, true)
            && ! in_array('saml', $methods, true)
        ) {
            $methods[] = 'wordpress_login';
        }

        return $methods;
    }

    /**
     * Ensure authz payload has version + tree (migrates legacy OR fields).
     *
     * @param array<string, mixed> $authz
     * @return array<string, mixed>
     */
    public static function normalizeAuthz(array $authz): array
    {
        if (isset($authz['tree']) && is_array($authz['tree']) && ($authz['version'] ?? 0) >= self::VERSION) {
            $authz['version'] = self::VERSION;
            $authz['tree'] = self::sanitizeNode($authz['tree']);

            return $authz;
        }

        $tree = self::fromLegacy($authz);

        return [
            'version' => self::VERSION,
            'tree' => $tree,
            // Keep legacy mirrors for older clients during transition.
            'mode' => (string) ($authz['mode'] ?? 'default_deny'),
            'roles' => $authz['roles'] ?? [],
            'capabilities' => $authz['capabilities'] ?? [],
            'users' => $authz['users'] ?? [],
            'access_groups' => $authz['access_groups'] ?? [],
            'allow_users' => $authz['allow_users'] ?? [],
            'deny_users' => $authz['deny_users'] ?? [],
        ];
    }

    /**
     * Build a tree from legacy flat OR authz.
     *
     * @param array<string, mixed> $authz
     * @return array<string, mixed>
     */
    public static function fromLegacy(array $authz): array
    {
        $mode = (string) ($authz['mode'] ?? 'default_deny');
        if ($mode === 'allow_all') {
            $tree = self::pred(self::PRED_ALLOW_ALL);
        } elseif ($mode === 'any_logged_in') {
            $tree = self::pred(self::PRED_ANY_LOGGED_IN);
        } else {
            $leaves = [];
            $groups = array_values(array_filter(array_map('intval', (array) ($authz['access_groups'] ?? []))));
            if ($groups !== []) {
                $leaves[] = self::pred(self::PRED_ACCESS_GROUPS, ['ids' => $groups]);
            }
            $roles = array_values(array_filter(array_map('strval', (array) ($authz['roles'] ?? []))));
            if ($roles !== []) {
                $leaves[] = self::pred(self::PRED_ROLES, ['roles' => $roles]);
            }
            $caps = array_values(array_filter(array_map('strval', (array) ($authz['capabilities'] ?? []))));
            if ($caps !== []) {
                $leaves[] = self::pred(self::PRED_CAPABILITIES, ['capabilities' => $caps]);
            }
            $users = array_values(array_filter(array_map('intval', (array) ($authz['users'] ?? []))));
            if ($users !== []) {
                $leaves[] = self::pred(self::PRED_USER_IDS, ['ids' => $users]);
            }
            $allowUsers = array_values(array_filter(array_map('intval', (array) ($authz['allow_users'] ?? []))));
            if ($allowUsers !== []) {
                $leaves[] = self::pred(self::PRED_USER_IDS, ['ids' => $allowUsers]);
            }
            // Legacy also allowed global authorized-user table as an OR branch.
            $leaves[] = self::pred(self::PRED_AUTHORIZED_USER);
            // Email domain was implicit OR when Pro — keep as leaf; eval gates on license.
            $leaves[] = self::pred(self::PRED_EMAIL_DOMAIN);

            $concrete = array_values(array_filter($leaves, static fn (array $l): bool => ! in_array($l['type'] ?? '', [
                self::PRED_AUTHORIZED_USER,
                self::PRED_EMAIL_DOMAIN,
            ], true)));

            if ($concrete !== []) {
                // Keep authorized_user + email as additional OR branches (legacy behavior).
                $tree = self::combine('or', $leaves);
            } else {
                // Empty default_deny with no lists: still OR of authorized_user + email (legacy).
                $tree = self::combine('or', [
                    self::pred(self::PRED_AUTHORIZED_USER),
                    self::pred(self::PRED_EMAIL_DOMAIN),
                ]);
            }
        }

        $denyUsers = array_values(array_filter(array_map('intval', (array) ($authz['deny_users'] ?? []))));
        if ($denyUsers !== []) {
            $tree = self::combine('and', [
                self::combine('not', [self::pred(self::PRED_USER_IDS, ['ids' => $denyUsers])]),
                $tree,
            ]);
        }

        return $tree;
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function pred(string $type, array $params = []): array
    {
        return ['op' => 'pred', 'type' => $type, 'params' => $params];
    }

    /**
     * @param list<array<string, mixed>> $children
     * @return array<string, mixed>
     */
    public static function combine(string $op, array $children): array
    {
        if ($op === 'not') {
            return ['op' => 'not', 'children' => [self::sanitizeNode($children[0] ?? self::pred(self::PRED_ALLOW_ALL))]];
        }
        if (count($children) === 1) {
            return self::sanitizeNode($children[0]);
        }

        return [
            'op' => $op,
            'children' => array_map([self::class, 'sanitizeNode'], array_values($children)),
        ];
    }

    /**
     * Build from Simple Who criteria.
     *
     * @param list<array<string, mixed>> $preds
     * @return array<string, mixed>
     */
    public static function fromSimple(array $preds, string $match): array
    {
        $match = $match === 'all' ? 'and' : 'or';
        if ($preds === []) {
            return self::pred(self::PRED_ALLOW_ALL);
        }
        if (count($preds) === 1) {
            return self::sanitizeNode($preds[0]);
        }

        return self::combine($match, $preds);
    }

    /**
     * @param array<string, mixed> $node
     * @return array<string, mixed>
     */
    public static function sanitizeNode(array $node): array
    {
        $op = sanitize_key((string) ($node['op'] ?? ''));
        if ($op === 'pred') {
            $type = sanitize_key((string) ($node['type'] ?? ''));
            $params = is_array($node['params'] ?? null) ? $node['params'] : [];

            return ['op' => 'pred', 'type' => $type, 'params' => self::sanitizeParams($type, $params)];
        }
        if ($op === 'not') {
            $child = is_array($node['children'][0] ?? null) ? $node['children'][0] : self::pred(self::PRED_ALLOW_ALL);

            return ['op' => 'not', 'children' => [self::sanitizeNode($child)]];
        }
        if ($op === 'and' || $op === 'or') {
            $children = [];
            foreach ((array) ($node['children'] ?? []) as $child) {
                if (is_array($child)) {
                    $children[] = self::sanitizeNode($child);
                }
            }

            return ['op' => $op, 'children' => $children];
        }

        // Fail closed: unknown/empty ops sanitize to an empty AND (always deny).
        return ['op' => 'and', 'children' => []];
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private static function sanitizeParams(string $type, array $params): array
    {
        return match ($type) {
            self::PRED_USER_IDS, self::PRED_ACCESS_GROUPS => [
                'ids' => array_values(array_filter(array_map('intval', (array) ($params['ids'] ?? [])))),
            ],
            self::PRED_ROLES => [
                'roles' => array_values(array_filter(array_map('sanitize_key', array_map('strval', (array) ($params['roles'] ?? []))))),
            ],
            self::PRED_CAPABILITIES => [
                'capabilities' => array_values(array_filter(array_map('sanitize_key', array_map('strval', (array) ($params['capabilities'] ?? []))))),
            ],
            default => [],
        };
    }

    /**
     * @param array<string, mixed> $tree
     * @return list<string>
     */
    public static function validate(array $tree, array $authMethods = []): array
    {
        $errors = [];
        $nodes = 0;
        self::walkValidate($tree, 1, $nodes, $errors);
        if ($nodes > self::MAX_NODES) {
            /* translators: %d: value */
            $errors[] = sprintf(__('Authorization tree exceeds %d nodes.', 'ncdlabs-site-access-policies'), self::MAX_NODES);
        }

        if (self::hasPasswordHolderAndIdentityConflict($tree, $authMethods)) {
            $errors[] = __('password_holder cannot be AND-combined with identity rules when password/passkey are the only sign-in methods (no WordPress user is bound).', 'ncdlabs-site-access-policies');
        }

        return array_values(array_unique($errors));
    }

    /**
     * @param array<string, mixed> $node
     * @param list<string> $errors
     */
    private static function walkValidate(array $node, int $depth, int &$nodes, array &$errors): void
    {
        if ($depth > self::MAX_DEPTH) {
            /* translators: %d: value */
            $errors[] = sprintf(__('Authorization tree exceeds depth %d.', 'ncdlabs-site-access-policies'), self::MAX_DEPTH);

            return;
        }
        ++$nodes;
        $op = (string) ($node['op'] ?? '');
        if ($op === 'pred') {
            $type = (string) ($node['type'] ?? '');
            $allowed = [
                self::PRED_ALLOW_ALL,
                self::PRED_ANY_LOGGED_IN,
                self::PRED_USER_IDS,
                self::PRED_ROLES,
                self::PRED_CAPABILITIES,
                self::PRED_ACCESS_GROUPS,
                self::PRED_EMAIL_DOMAIN,
                self::PRED_PASSWORD_HOLDER,
                self::PRED_PASSKEY_HOLDER,
                self::PRED_AUTHORIZED_USER,
            ];
            if (! in_array($type, $allowed, true)) {
                /* translators: %s: value */
                $errors[] = sprintf(__('Unknown authorization predicate: %s', 'ncdlabs-site-access-policies'), $type);
            }

            return;
        }
        if ($op === 'not') {
            $children = (array) ($node['children'] ?? []);
            if (count($children) !== 1 || ! is_array($children[0] ?? null)) {
                $errors[] = __('NOT groups require exactly one child.', 'ncdlabs-site-access-policies');

                return;
            }
            self::walkValidate($children[0], $depth + 1, $nodes, $errors);

            return;
        }
        if ($op === 'and' || $op === 'or') {
            $children = (array) ($node['children'] ?? []);
            if ($children === []) {
                /* translators: %s: value */
                $errors[] = sprintf(__('%s groups require at least one child.', 'ncdlabs-site-access-policies'), strtoupper($op));

                return;
            }
            foreach ($children as $child) {
                if (! is_array($child)) {
                    $errors[] = __('Invalid child node in authorization tree.', 'ncdlabs-site-access-policies');
                    continue;
                }
                self::walkValidate($child, $depth + 1, $nodes, $errors);
            }

            return;
        }
        $errors[] = __('Invalid authorization tree operator.', 'ncdlabs-site-access-policies');
    }

    /**
     * @param array<string, mixed> $tree
     * @param list<string> $authMethods
     */
    public static function hasPasswordHolderAndIdentityConflict(array $tree, array $authMethods): bool
    {
        $methods = array_values(array_intersect(
            $authMethods,
            ['password', 'passkey', 'wordpress_login', 'idp', 'oidc', 'saml']
        ));
        $canBindUser = (bool) array_intersect($methods, ['wordpress_login', 'idp', 'oidc', 'saml']);
        if ($canBindUser || $methods === []) {
            return false;
        }

        return self::findAndConflict($tree);
    }

    /** @param array<string, mixed> $node */
    private static function findAndConflict(array $node): bool
    {
        $op = (string) ($node['op'] ?? '');
        if ($op === 'and') {
            $hasHolder = false;
            $hasIdentity = false;
            foreach ((array) ($node['children'] ?? []) as $child) {
                if (! is_array($child)) {
                    continue;
                }
                if (self::findAndConflict($child)) {
                    return true;
                }
                [$forcesHolder, $forcesIdentity] = self::forcesHolderAndIdentity($child);
                $hasHolder = $hasHolder || $forcesHolder;
                $hasIdentity = $hasIdentity || $forcesIdentity;
            }

            return $hasHolder && $hasIdentity;
        }
        if ($op === 'or' || $op === 'not') {
            foreach ((array) ($node['children'] ?? []) as $child) {
                if (is_array($child) && self::findAndConflict($child)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Types forced by this subtree for AND-conflict detection.
     * OR/NOT do not force holder+identity onto a parent AND (alternatives / negation).
     *
     * @param array<string, mixed> $node
     * @return array{0: bool, 1: bool}
     */
    private static function forcesHolderAndIdentity(array $node): array
    {
        $op = (string) ($node['op'] ?? '');
        if ($op === 'pred') {
            $type = (string) ($node['type'] ?? '');

            return [
                $type === self::PRED_PASSWORD_HOLDER || $type === self::PRED_PASSKEY_HOLDER,
                in_array($type, self::IDENTITY_PREDS, true),
            ];
        }
        if ($op === 'and') {
            $hasHolder = false;
            $hasIdentity = false;
            foreach ((array) ($node['children'] ?? []) as $child) {
                if (! is_array($child)) {
                    continue;
                }
                [$forcesHolder, $forcesIdentity] = self::forcesHolderAndIdentity($child);
                $hasHolder = $hasHolder || $forcesHolder;
                $hasIdentity = $hasIdentity || $forcesIdentity;
            }

            return [$hasHolder, $hasIdentity];
        }

        return [false, false];
    }

    /**
     * @param array<string, mixed> $node
     * @return list<string>
     */
    private static function collectPredTypes(array $node): array
    {
        $op = (string) ($node['op'] ?? '');
        if ($op === 'pred') {
            return [(string) ($node['type'] ?? '')];
        }
        $types = [];
        foreach ((array) ($node['children'] ?? []) as $child) {
            if (is_array($child)) {
                $types = array_merge($types, self::collectPredTypes($child));
            }
        }

        return $types;
    }

    /**
     * Evaluate tree. $resolvers override WP lookups for tests.
     *
     * @param array<string, mixed> $tree
     * @param array<string, mixed> $context
     * @param array<string, callable> $resolvers
     * @return array{allowed: bool, reason: string, trace?: list<array<string, mixed>>}
     */
    public static function evaluate(array $tree, array $context, array $resolvers = [], bool $trace = false): array
    {
        $traceOut = [];
        $allowed = self::evalNode($tree, $context, $resolvers, $trace, $traceOut, 'root');
        $result = [
            'allowed' => $allowed,
            'reason' => $allowed ? 'tree_allow' : 'tree_deny',
        ];
        if ($trace) {
            $result['trace'] = $traceOut;
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $node
     * @param array<string, mixed> $context
     * @param array<string, callable> $resolvers
     * @param list<array<string, mixed>> $traceOut
     */
    private static function evalNode(
        array $node,
        array $context,
        array $resolvers,
        bool $trace,
        array &$traceOut,
        string $path
    ): bool {
        $op = (string) ($node['op'] ?? '');
        if ($op === 'pred') {
            $ok = self::evalPred($node, $context, $resolvers);
            if ($trace) {
                $traceOut[] = [
                    'path' => $path,
                    'op' => 'pred',
                    'type' => $node['type'] ?? '',
                    'result' => $ok,
                ];
            }

            return $ok;
        }
        if ($op === 'not') {
            $child = is_array($node['children'][0] ?? null) ? $node['children'][0] : null;
            $inner = $child ? self::evalNode($child, $context, $resolvers, $trace, $traceOut, $path . '.not') : false;
            $ok = ! $inner;
            if ($trace) {
                $traceOut[] = ['path' => $path, 'op' => 'not', 'result' => $ok];
            }

            return $ok;
        }
        if ($op === 'and') {
            $children = (array) ($node['children'] ?? []);
            if ($children === []) {
                return false;
            }
            foreach ($children as $i => $child) {
                if (! is_array($child) || ! self::evalNode($child, $context, $resolvers, $trace, $traceOut, $path . '.and' . $i)) {
                    if ($trace) {
                        $traceOut[] = ['path' => $path, 'op' => 'and', 'result' => false];
                    }

                    return false;
                }
            }
            if ($trace) {
                $traceOut[] = ['path' => $path, 'op' => 'and', 'result' => true];
            }

            return true;
        }
        if ($op === 'or') {
            $children = (array) ($node['children'] ?? []);
            if ($children === []) {
                return false;
            }
            foreach ($children as $i => $child) {
                if (is_array($child) && self::evalNode($child, $context, $resolvers, $trace, $traceOut, $path . '.or' . $i)) {
                    if ($trace) {
                        $traceOut[] = ['path' => $path, 'op' => 'or', 'result' => true];
                    }

                    return true;
                }
            }
            if ($trace) {
                $traceOut[] = ['path' => $path, 'op' => 'or', 'result' => false];
            }

            return false;
        }

        return false;
    }

    /**
     * @param array<string, mixed> $node
     * @param array<string, mixed> $context
     * @param array<string, callable> $resolvers
     */
    private static function evalPred(array $node, array $context, array $resolvers): bool
    {
        $type = (string) ($node['type'] ?? '');
        $params = is_array($node['params'] ?? null) ? $node['params'] : [];
        $userId = (int) ($context['wp_user_id'] ?? 0);

        return match ($type) {
            self::PRED_ALLOW_ALL => true,
            self::PRED_PASSWORD_HOLDER => ! empty($context['password_ok']),
            self::PRED_PASSKEY_HOLDER => ! empty($context['passkey_ok']),
            self::PRED_ANY_LOGGED_IN => $userId > 0,
            self::PRED_USER_IDS => $userId > 0 && in_array($userId, array_map('intval', (array) ($params['ids'] ?? [])), true),
            self::PRED_ROLES => self::userHasRole($userId, array_map('strval', (array) ($params['roles'] ?? [])), $resolvers),
            self::PRED_CAPABILITIES => self::userHasCap($userId, array_map('strval', (array) ($params['capabilities'] ?? [])), $resolvers),
            self::PRED_ACCESS_GROUPS => self::userInGroups($userId, array_map('intval', (array) ($params['ids'] ?? [])), $resolvers),
            self::PRED_EMAIL_DOMAIN => self::emailAllowed($userId, $resolvers),
            self::PRED_AUTHORIZED_USER => self::isAuthorizedRecord($userId, $resolvers),
            default => false,
        };
    }

    /** @param array<string, callable> $resolvers */
    private static function userHasRole(int $userId, array $roles, array $resolvers): bool
    {
        if ($userId <= 0 || $roles === []) {
            return false;
        }
        if (isset($resolvers['roles'])) {
            $have = (array) $resolvers['roles']($userId);

            return (bool) array_intersect($roles, $have);
        }
        $user = get_userdata($userId);
        if (! $user) {
            return false;
        }

        return (bool) array_intersect($roles, $user->roles);
    }

    /** @param array<string, callable> $resolvers */
    private static function userHasCap(int $userId, array $caps, array $resolvers): bool
    {
        if ($userId <= 0 || $caps === []) {
            return false;
        }
        if (isset($resolvers['can'])) {
            foreach ($caps as $cap) {
                if ($resolvers['can']($userId, $cap)) {
                    return true;
                }
            }

            return false;
        }
        foreach ($caps as $cap) {
            if (user_can($userId, $cap)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, callable> $resolvers */
    private static function userInGroups(int $userId, array $groupIds, array $resolvers): bool
    {
        if ($userId <= 0 || $groupIds === []) {
            return false;
        }
        if (isset($resolvers['groups'])) {
            return (bool) $resolvers['groups']($userId, $groupIds);
        }

        return false;
    }

    /** @param array<string, callable> $resolvers */
    private static function emailAllowed(int $userId, array $resolvers): bool
    {
        if ($userId <= 0) {
            return false;
        }
        if (isset($resolvers['email'])) {
            return (bool) $resolvers['email']($userId);
        }

        return false;
    }

    /** @param array<string, callable> $resolvers */
    private static function isAuthorizedRecord(int $userId, array $resolvers): bool
    {
        if ($userId <= 0) {
            return false;
        }
        if (isset($resolvers['authorized'])) {
            return (bool) $resolvers['authorized']($userId);
        }

        return false;
    }

    /** Human-readable summary. @param array<string, mixed> $tree */
    public static function summarize(array $tree): string
    {
        $op = (string) ($tree['op'] ?? '');
        if ($op === 'pred') {
            return self::summarizePred($tree);
        }
        if ($op === 'not') {
            $inner = is_array($tree['children'][0] ?? null) ? self::summarize($tree['children'][0]) : '?';

            return sprintf(
                /* translators: %s: nested authorization rule summary */
                __('NOT (%s)', 'ncdlabs-site-access-policies'),
                $inner
            );
        }
        if ($op === 'and' || $op === 'or') {
            $parts = [];
            foreach ((array) ($tree['children'] ?? []) as $child) {
                if (is_array($child)) {
                    $parts[] = self::summarize($child);
                }
            }
            $join = $op === 'and'
                ? __(' AND ', 'ncdlabs-site-access-policies')
                : __(' OR ', 'ncdlabs-site-access-policies');

            return '(' . implode($join, $parts) . ')';
        }

        return __('deny', 'ncdlabs-site-access-policies');
    }

    /** @param array<string, mixed> $pred */
    private static function summarizePred(array $pred): string
    {
        $type = (string) ($pred['type'] ?? '');
        $params = is_array($pred['params'] ?? null) ? $pred['params'] : [];

        return match ($type) {
            self::PRED_ALLOW_ALL => __('Anyone who completes authentication', 'ncdlabs-site-access-policies'),
            self::PRED_ANY_LOGGED_IN => __('Any logged-in user', 'ncdlabs-site-access-policies'),
            self::PRED_PASSWORD_HOLDER => __('Password holder', 'ncdlabs-site-access-policies'),
            self::PRED_PASSKEY_HOLDER => __('Passkey holder', 'ncdlabs-site-access-policies'),
            /* translators: %s: value */
            self::PRED_USER_IDS => sprintf(__('User in {%s}', 'ncdlabs-site-access-policies'), implode(',', array_map('intval', (array) ($params['ids'] ?? [])))),
            /* translators: %s: value */
            self::PRED_ROLES => sprintf(__('Role in {%s}', 'ncdlabs-site-access-policies'), implode(',', array_map('strval', (array) ($params['roles'] ?? [])))),
            /* translators: %s: value */
            self::PRED_CAPABILITIES => sprintf(__('Capability in {%s}', 'ncdlabs-site-access-policies'), implode(',', array_map('strval', (array) ($params['capabilities'] ?? [])))),
            /* translators: %s: value */
            self::PRED_ACCESS_GROUPS => sprintf(__('Access group in {%s}', 'ncdlabs-site-access-policies'), implode(',', array_map('intval', (array) ($params['ids'] ?? [])))),
            self::PRED_EMAIL_DOMAIN => __('Approved email domain', 'ncdlabs-site-access-policies'),
            self::PRED_AUTHORIZED_USER => __('Authorized user record', 'ncdlabs-site-access-policies'),
            default => $type,
        };
    }
}
