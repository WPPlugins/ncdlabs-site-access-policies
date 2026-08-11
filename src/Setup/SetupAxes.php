<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Setup;

use WPAccessPolicyManager\Authorization\AuthzTree;
use WPAccessPolicyManager\Domain\Policy\ScopeType;
use WPAccessPolicyManager\Licensing\Edition;

/**
 * Pure Where × Who × Posture composition for the setup wizard.
 * Recipes only seed defaults; policy payloads are built from axes.
 */
final class SetupAxes
{
    public const WHO_VALUES = [
        'gate',
        'staff',
        'users',
        'roles',
        'email_domain',
        'access_groups',
        'idp',
        'custom',
        'none',
    ];

    public const POSTURE_VALUES = ['enforce', 'observe', 'lockdown'];

    /** @return array<string, list<array<string, mixed>>> */
    public static function axisCatalog(): array
    {
        return [
            'scope' => [
                ['id' => 'entire_site', 'label' => __('Entire site', 'ncdlabs-site-access-policies'), 'requires_value' => false],
                ['id' => 'path', 'label' => __('Path', 'ncdlabs-site-access-policies'), 'requires_value' => true],
                ['id' => 'hostname', 'label' => __('Domain name', 'ncdlabs-site-access-policies'), 'requires_value' => true],
                ['id' => 'hostname_path', 'label' => __('Domain name + path', 'ncdlabs-site-access-policies'), 'requires_value' => true],
            ],
            'who' => [
                ['id' => 'gate', 'label' => __('Shared password', 'ncdlabs-site-access-policies'), 'edition' => Edition::Free->value],
                ['id' => 'staff', 'label' => __('Any logged-in user', 'ncdlabs-site-access-policies'), 'edition' => Edition::Free->value],
                ['id' => 'users', 'label' => __('Specific users', 'ncdlabs-site-access-policies'), 'edition' => Edition::Free->value],
                ['id' => 'roles', 'label' => __('Specific roles', 'ncdlabs-site-access-policies'), 'edition' => Edition::Free->value],
                ['id' => 'email_domain', 'label' => __('Email domain', 'ncdlabs-site-access-policies'), 'edition' => Edition::Pro->value],
                ['id' => 'access_groups', 'label' => __('Access groups', 'ncdlabs-site-access-policies'), 'edition' => Edition::Pro->value],
                ['id' => 'idp', 'label' => __('Identity provider (SSO)', 'ncdlabs-site-access-policies'), 'edition' => Edition::Enterprise->value],
                ['id' => 'custom', 'label' => __('Custom (methods + authorization)', 'ncdlabs-site-access-policies'), 'edition' => Edition::Free->value],
            ],
            'posture' => [
                ['id' => 'enforce', 'label' => __('Enforce now', 'ncdlabs-site-access-policies')],
                ['id' => 'observe', 'label' => __('Observe only', 'ncdlabs-site-access-policies')],
                ['id' => 'lockdown', 'label' => __('Lockdown unmatched traffic', 'ncdlabs-site-access-policies')],
            ],
        ];
    }

    /** @return array{scope_type: string, scope_value: string, who: string, posture: string} */
    public static function recipeDefaults(string $recipeId): array
    {
        return match ($recipeId) {
            'staging_gate' => [
                'scope_type' => 'entire_site',
                'scope_value' => '',
                'who' => 'gate',
                'posture' => 'lockdown',
            ],
            'policy_driven' => [
                'scope_type' => 'entire_site',
                'scope_value' => '',
                'who' => 'custom',
                'posture' => 'enforce',
            ],
            'user_driven' => [
                'scope_type' => 'entire_site',
                'scope_value' => '',
                'who' => 'users',
                'posture' => 'enforce',
            ],
            'staff_access' => [
                'scope_type' => 'entire_site',
                'scope_value' => '',
                'who' => 'staff',
                'posture' => 'enforce',
            ],
            'role_driven' => [
                'scope_type' => 'entire_site',
                'scope_value' => '',
                'who' => 'roles',
                'posture' => 'enforce',
            ],
            'path_protection' => [
                'scope_type' => 'path',
                'scope_value' => '/private/*',
                'who' => 'gate',
                'posture' => 'enforce',
            ],
            'observe' => [
                'scope_type' => 'entire_site',
                'scope_value' => '',
                'who' => 'none',
                'posture' => 'observe',
            ],
            'lockdown' => [
                'scope_type' => 'entire_site',
                'scope_value' => '',
                'who' => 'roles',
                'posture' => 'lockdown',
            ],
            'email_domain' => [
                'scope_type' => 'entire_site',
                'scope_value' => '',
                'who' => 'email_domain',
                'posture' => 'enforce',
            ],
            'access_groups' => [
                'scope_type' => 'entire_site',
                'scope_value' => '',
                'who' => 'access_groups',
                'posture' => 'enforce',
            ],
            'idp' => [
                'scope_type' => 'entire_site',
                'scope_value' => '',
                'who' => 'idp',
                'posture' => 'enforce',
            ],
            default => [
                'scope_type' => 'entire_site',
                'scope_value' => '',
                'who' => 'gate',
                'posture' => 'enforce',
            ],
        };
    }

    public static function whoEdition(string $who): Edition
    {
        return match ($who) {
            'email_domain', 'access_groups' => Edition::Pro,
            'idp' => Edition::Enterprise,
            default => Edition::Free,
        };
    }

    /**
     * @param array<string, mixed> $params normalized setup params
     * @return array<string, mixed> params with who + posture resolved
     */
    public static function resolve(string $recipeId, array $params): array
    {
        $defaults = self::recipeDefaults($recipeId);

        $who = sanitize_key((string) ($params['who'] ?? ''));
        if ($who === '' || ! in_array($who, self::WHO_VALUES, true)) {
            $legacyStyle = sanitize_key((string) ($params['access_style'] ?? ''));
            if (in_array($legacyStyle, ['gate', 'staff', 'roles', 'users'], true)) {
                $who = $legacyStyle;
            } else {
                $who = $defaults['who'];
            }
        }

        $posture = sanitize_key((string) ($params['posture'] ?? ''));
        if ($posture === '' || ! in_array($posture, self::POSTURE_VALUES, true)) {
            $posture = $defaults['posture'];
        }

        // Legacy deny_default bumps enforce → lockdown when explicitly requested.
        if (! empty($params['deny_default']) && $posture === 'enforce') {
            $posture = 'lockdown';
        }

        if ($who === 'none' && $posture !== 'observe') {
            $message = __('Observe-only access (who=none) requires observe posture.', 'ncdlabs-site-access-policies');
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message is not HTML output
            throw new \InvalidArgumentException($message);
        }

        $scopeType = sanitize_key((string) ($params['scope_type'] ?? ''));
        if ($scopeType === '' || ! in_array($scopeType, ['entire_site', 'path', 'hostname', 'hostname_path'], true)) {
            $scopeType = $defaults['scope_type'];
        }
        $scopeValue = sanitize_text_field((string) ($params['scope_value'] ?? ''));
        if ($scopeType === 'entire_site') {
            $scopeValue = '';
        } elseif ($scopeValue === '') {
            $scopeValue = $defaults['scope_value'];
        }

        $params['who'] = $who;
        $params['posture'] = $posture;
        $params['scope_type'] = $scopeType;
        $params['scope_value'] = $scopeValue;
        $params['recipe'] = $recipeId;

        return $params;
    }

    /**
     * @param array<string, mixed> $params resolved params
     */
    public static function validateForApply(array $params): void
    {
        $scopeType = (string) ($params['scope_type'] ?? 'entire_site');
        $scopeValue = trim((string) ($params['scope_value'] ?? ''));
        if ($scopeType !== 'entire_site' && $scopeValue === '') {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message is not HTML output
            throw new \InvalidArgumentException(__('Enter a scope value for path or domain name protection.', 'ncdlabs-site-access-policies'));
        }

        $scopeErrors = (new \WPAccessPolicyManager\Policy\ScopeMatcher())->validate($scopeType, $scopeValue);
        if ($scopeErrors !== []) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message is not HTML output
            throw new \InvalidArgumentException((string) $scopeErrors[0]);
        }

        if (($params['who'] ?? '') === 'users' && ($params['user_ids'] ?? []) === []) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message is not HTML output
            throw new \InvalidArgumentException(__('Authorize at least one WordPress user.', 'ncdlabs-site-access-policies'));
        }

        if (($params['who'] ?? '') === 'none' && ($params['posture'] ?? '') !== 'observe') {
            $message = __('Observe-only access (who=none) requires observe posture.', 'ncdlabs-site-access-policies');
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message is not HTML output
            throw new \InvalidArgumentException($message);
        }
    }

    public static function needsPolicy(array $params): bool
    {
        $who = (string) ($params['who'] ?? '');
        $posture = (string) ($params['posture'] ?? '');

        if ($who === 'idp') {
            return false;
        }

        if ($posture === 'observe' && $who === 'none') {
            return false;
        }

        return true;
    }

    public static function composedLabel(array $params, string $recipeLabel = ''): string
    {
        $scopeType = (string) ($params['scope_type'] ?? 'entire_site');
        $scopeValue = (string) ($params['scope_value'] ?? '');
        $where = match ($scopeType) {
            'path' => $scopeValue !== '' ? $scopeValue : __('path', 'ncdlabs-site-access-policies'),
            'hostname' => $scopeValue !== '' ? $scopeValue : __('domain name', 'ncdlabs-site-access-policies'),
            'hostname_path' => $scopeValue !== '' ? $scopeValue : __('domain name + path', 'ncdlabs-site-access-policies'),
            default => __('Entire site', 'ncdlabs-site-access-policies'),
        };

        $whoLabels = [
            'gate' => __('Shared password', 'ncdlabs-site-access-policies'),
            'staff' => __('Any logged-in user', 'ncdlabs-site-access-policies'),
            'users' => __('Specific users', 'ncdlabs-site-access-policies'),
            'roles' => __('Specific roles', 'ncdlabs-site-access-policies'),
            'email_domain' => __('Email domain', 'ncdlabs-site-access-policies'),
            'access_groups' => __('Access groups', 'ncdlabs-site-access-policies'),
            'idp' => __('Identity provider', 'ncdlabs-site-access-policies'),
            'custom' => __('Custom access', 'ncdlabs-site-access-policies'),
            'none' => __('Observe only', 'ncdlabs-site-access-policies'),
        ];
        $who = $whoLabels[(string) ($params['who'] ?? 'gate')] ?? (string) ($params['who'] ?? '');

        $postureLabels = [
            'enforce' => __('Enforce', 'ncdlabs-site-access-policies'),
            'observe' => __('Observe', 'ncdlabs-site-access-policies'),
            'lockdown' => __('Lockdown', 'ncdlabs-site-access-policies'),
        ];
        $posture = $postureLabels[(string) ($params['posture'] ?? 'enforce')] ?? (string) ($params['posture'] ?? '');

        $summary = sprintf('%s · %s · %s', $where, $who, $posture);
        if ($recipeLabel !== '') {
            return $summary;
        }

        return $summary;
    }

    /**
     * @param array<string, mixed> $params resolved params
     * @return array<string, mixed> policy create/update payload
     */
    public static function policyPayload(string $recipeId, array $params): array
    {
        $posture = (string) $params['posture'];
        $who = (string) $params['who'];

        $session = [
            'session_duration' => (int) $params['session_duration'],
            'idle_timeout' => (int) $params['idle_timeout'],
            'default_action' => 'allow',
        ];

        $base = [
            'name' => self::policyName($recipeId, $params),
            'status' => 'enabled',
            'sort_order' => 0,
            'auth_mode' => $params['auth_mode'],
            'behavior' => $session,
            'observe_only' => $posture === 'observe' ? 1 : 0,
            'scope_type' => ScopeType::mapSetupAlias(
                (string) $params['scope_type'],
                (string) $params['scope_value']
            ),
            'scope_value' => (string) $params['scope_value'],
            'auth_methods' => [],
            'authz' => ['mode' => 'default_deny'],
        ];

        $payload = match ($who) {
            'gate' => array_merge($base, [
                'auth_methods' => ! empty($params['include_passkey']) ? ['password', 'passkey'] : ['password'],
                'authz' => AuthzTree::normalizeAuthz(['mode' => 'allow_all']),
            ]),
            'staff' => array_merge($base, [
                'auth_methods' => ['wordpress_login'],
                'authz' => AuthzTree::normalizeAuthz(['mode' => 'any_logged_in']),
            ]),
            'users' => array_merge($base, [
                'auth_methods' => ['wordpress_login'],
                'authz' => AuthzTree::normalizeAuthz([
                    'mode' => 'default_deny',
                    'users' => $params['user_ids'],
                ]),
            ]),
            'roles' => array_merge($base, self::rolesWhoPayload($params, $recipeId)),
            'email_domain' => array_merge($base, [
                'auth_methods' => ['wordpress_login'],
                'authz' => AuthzTree::normalizeAuthz([
                    'version' => AuthzTree::VERSION,
                    'tree' => AuthzTree::pred(AuthzTree::PRED_EMAIL_DOMAIN),
                    'mode' => 'default_deny',
                ]),
            ]),
            'access_groups' => array_merge($base, [
                'auth_methods' => ['wordpress_login'],
                'authz' => AuthzTree::normalizeAuthz([
                    'mode' => 'default_deny',
                    'access_groups' => [],
                ]),
            ]),
            'custom' => array_merge($base, [
                'auth_methods' => ($params['auth_methods'] ?? []) !== [] ? $params['auth_methods'] : ['password'],
                'authz' => AuthzTree::normalizeAuthz(self::authzFromParams($params)),
            ]),
            default => array_merge($base, [
                'auth_methods' => ($params['auth_methods'] ?? []) !== [] ? $params['auth_methods'] : ['password'],
                'authz' => AuthzTree::normalizeAuthz(['mode' => 'allow_all']),
            ]),
        };

        $methods = is_array($payload['auth_methods'] ?? null) ? array_map('strval', $payload['auth_methods']) : [];
        $behavior = is_array($payload['behavior'] ?? null) ? $payload['behavior'] : [];
        if (\in_array('wordpress_login', $methods, true)) {
            $loginUrl = trim((string) ($params['login_url'] ?? ''));
            if ($loginUrl !== '') {
                $behavior['login_url'] = $loginUrl;
            }
            $payload['behavior'] = \WPAccessPolicyManager\Support\LoginUrl::ensureBehaviorLoginUrl($behavior, $methods);
        } else {
            unset($behavior['login_url']);
            $payload['behavior'] = $behavior;
        }

        return $payload;
    }

    /** @param array<string, mixed> $params @return array<string, mixed> */
    private static function rolesWhoPayload(array $params, string $recipeId): array
    {
        $roles = $params['roles'] !== [] ? $params['roles'] : (
            $recipeId === 'lockdown' ? ['administrator'] : ['administrator', 'editor']
        );

        $methods = ['wordpress_login'];
        if ($recipeId === 'lockdown' && (
            ($params['password'] ?? '') !== '' || in_array('password', $params['auth_methods'] ?? [], true)
        )) {
            $methods = ['password', 'wordpress_login'];
        }

        return [
            'auth_methods' => $methods,
            'authz' => AuthzTree::normalizeAuthz([
                'mode' => 'default_deny',
                'roles' => $roles,
            ]),
        ];
    }

    /** @param array<string, mixed> $params @return array<string, mixed> */
    private static function authzFromParams(array $params): array
    {
        $mode = $params['authz_mode'] !== '' ? $params['authz_mode'] : 'allow_all';
        if (! in_array($mode, ['allow_all', 'any_logged_in', 'default_deny'], true)) {
            $mode = 'allow_all';
        }
        $authz = ['mode' => $mode];
        if ($mode === 'default_deny' && ($params['roles'] ?? []) !== []) {
            $authz['roles'] = $params['roles'];
        }
        if ($mode === 'default_deny' && ($params['user_ids'] ?? []) !== []) {
            $authz['users'] = $params['user_ids'];
        }

        return $authz;
    }

    /** @param array<string, mixed> $params */
    private static function policyName(string $recipeId, array $params): string
    {
        $labels = [
            'staging_gate' => __('Setup: Staging Gate', 'ncdlabs-site-access-policies'),
            'policy_driven' => __('Setup: Policy Driven', 'ncdlabs-site-access-policies'),
            'user_driven' => __('Setup: User Driven', 'ncdlabs-site-access-policies'),
            'staff_access' => __('Setup: Staff Access', 'ncdlabs-site-access-policies'),
            'role_driven' => __('Setup: Role Driven', 'ncdlabs-site-access-policies'),
            'path_protection' => __('Setup: Domain / Path Protection', 'ncdlabs-site-access-policies'),
            'lockdown' => __('Setup: Lockdown Allow Path', 'ncdlabs-site-access-policies'),
            'email_domain' => __('Setup: Email Domain', 'ncdlabs-site-access-policies'),
            'access_groups' => __('Setup: Access Groups', 'ncdlabs-site-access-policies'),
            'observe' => __('Setup: Observe', 'ncdlabs-site-access-policies'),
        ];

        if (isset($labels[$recipeId]) && (string) ($params['scope_type'] ?? '') === 'entire_site'
            && (string) ($params['who'] ?? '') === SetupAxes::recipeDefaults($recipeId)['who']) {
            return $labels[$recipeId];
        }

        if ((string) ($params['scope_type'] ?? '') !== 'entire_site') {
            return __('Setup: Domain / Path Protection', 'ncdlabs-site-access-policies');
        }

        return $labels[$recipeId] ?? __('Setup: Custom', 'ncdlabs-site-access-policies');
    }
}
