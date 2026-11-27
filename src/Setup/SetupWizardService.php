<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Setup;

use WPAccessPolicyManager\Application\Feedback\ReviewPromptService;
use WPAccessPolicyManager\Audit\AuditService;
use WPAccessPolicyManager\Auth\PasswordService;
use WPAccessPolicyManager\Authorization\AccessGroupService;
use WPAccessPolicyManager\Authorization\AuthorizationService;
use WPAccessPolicyManager\Authorization\AuthzTree;
use WPAccessPolicyManager\Authorization\EmailDomainService;
use WPAccessPolicyManager\Licensing\Edition;
use WPAccessPolicyManager\Licensing\LicenseService;
use WPAccessPolicyManager\Policy\PolicyRepository;
use WPAccessPolicyManager\Support\AddonRegistry;
use WPAccessPolicyManager\Support\NcdLabsAdminMenu;

final class SetupWizardService
{
    public function __construct(
        private readonly LicenseService $license,
        private readonly PolicyRepository $policies,
        private readonly PasswordService $passwords,
        private readonly AuthorizationService $authorization,
        private readonly AccessGroupService $groups,
        private readonly EmailDomainService $emailDomains,
        private readonly AuditService $audit,
        private readonly ReviewPromptService $reviewPrompt = new ReviewPromptService(),
    ) {
    }

    /** @return array{axes: array<string, mixed>, recipes: list<array<string, mixed>>, modes: list<array<string, mixed>>} */
    public function catalog(): array
    {
        $recipes = $this->recipes();
        $axes = SetupAxes::axisCatalog();
        $axes['who'] = array_map(function (array $option): array {
            $required = Edition::from($option['edition']);
            $option['available'] = $this->license->requires($required);
            $option['upgrade'] = $option['available'] ? null : $required->value;

            return $option;
        }, $axes['who']);

        return [
            'axes' => $axes,
            'recipes' => $recipes,
            'modes' => $recipes,
        ];
    }

    /** @return list<array<string, mixed>> */
    public function modes(): array
    {
        return $this->recipes();
    }

    /** @return list<array<string, mixed>> */
    private function recipes(): array
    {
        $catalog = [
            [
                'id' => 'staging_gate',
                'label' => __('Staging Gate', 'ncdlabs-site-access-policies'),
                'description' => __('Password-protect the whole site — ideal for staging and client previews.', 'ncdlabs-site-access-policies'),
                'edition' => Edition::Free->value,
                'fields' => ['password', 'passkey_optional', 'deny_default', 'session'],
                'defaults' => SetupAxes::recipeDefaults('staging_gate'),
                'suggested_who' => ['gate', 'users', 'roles', 'staff'],
            ],
            [
                'id' => 'policy_driven',
                'label' => __('Policy Driven', 'ncdlabs-site-access-policies'),
                'description' => __('Full control: choose scope, sign-in methods, and who may enter.', 'ncdlabs-site-access-policies'),
                'edition' => Edition::Free->value,
                'fields' => ['scope', 'methods', 'authz', 'session'],
                'defaults' => SetupAxes::recipeDefaults('policy_driven'),
            ],
            [
                'id' => 'user_driven',
                'label' => __('User Driven', 'ncdlabs-site-access-policies'),
                'description' => __('Only WordPress users you explicitly authorize can access the site.', 'ncdlabs-site-access-policies'),
                'edition' => Edition::Free->value,
                'fields' => ['scope', 'users', 'session'],
                'defaults' => SetupAxes::recipeDefaults('user_driven'),
                'suggested_scope' => ['entire_site', 'path', 'hostname'],
            ],
            [
                'id' => 'staff_access',
                'label' => __('Staff Access', 'ncdlabs-site-access-policies'),
                'description' => __('Any logged-in WordPress user can access the protected area.', 'ncdlabs-site-access-policies'),
                'edition' => Edition::Free->value,
                'fields' => ['scope', 'session'],
                'defaults' => SetupAxes::recipeDefaults('staff_access'),
            ],
            [
                'id' => 'role_driven',
                'label' => __('Role Driven', 'ncdlabs-site-access-policies'),
                'description' => __('Allow access based on WordPress roles (and optional capabilities).', 'ncdlabs-site-access-policies'),
                'edition' => Edition::Free->value,
                'fields' => ['scope', 'roles', 'session'],
                'defaults' => SetupAxes::recipeDefaults('role_driven'),
            ],
            [
                'id' => 'path_protection',
                'label' => __('Domain / Path Protection', 'ncdlabs-site-access-policies'),
                'description' => __('Protect a domain name or URL path; the rest of the site follows the Default Policy.', 'ncdlabs-site-access-policies'),
                'edition' => Edition::Free->value,
                'fields' => ['scope_required', 'access_style', 'password', 'roles', 'session'],
                'defaults' => SetupAxes::recipeDefaults('path_protection'),
                'suggested_who' => ['gate', 'users', 'roles', 'staff'],
            ],
            [
                'id' => 'observe',
                'label' => __('Observe / Soft Rollout', 'ncdlabs-site-access-policies'),
                'description' => __('Evaluate and audit without blocking visitors — safest first step on production.', 'ncdlabs-site-access-policies'),
                'edition' => Edition::Free->value,
                'fields' => ['global_observe'],
                'defaults' => SetupAxes::recipeDefaults('observe'),
            ],
            [
                'id' => 'lockdown',
                'label' => __('Lockdown', 'ncdlabs-site-access-policies'),
                'description' => __('Default deny unmatched traffic and require an explicit allow path.', 'ncdlabs-site-access-policies'),
                'edition' => Edition::Free->value,
                'fields' => ['roles', 'password', 'session'],
                'defaults' => SetupAxes::recipeDefaults('lockdown'),
            ],
            [
                'id' => 'email_domain',
                'label' => __('Email Domain', 'ncdlabs-site-access-policies'),
                'description' => __('Allow verified identities from approved company email domains.', 'ncdlabs-site-access-policies'),
                'edition' => Edition::Pro->value,
                'fields' => ['email_domain', 'email_mode', 'scope', 'session'],
                'defaults' => SetupAxes::recipeDefaults('email_domain'),
            ],
            [
                'id' => 'access_groups',
                'label' => __('Access Group Driven', 'ncdlabs-site-access-policies'),
                'description' => __('Authorize reusable Access Groups (developers, QA, clients).', 'ncdlabs-site-access-policies'),
                'edition' => Edition::Pro->value,
                'fields' => ['group_name', 'scope', 'session'],
                'defaults' => SetupAxes::recipeDefaults('access_groups'),
            ],
            [
                'id' => 'idp',
                'label' => __('Identity Provider (SSO)', 'ncdlabs-site-access-policies'),
                'description' => __('Enterprise single sign-on via an identity provider.', 'ncdlabs-site-access-policies'),
                'edition' => Edition::Enterprise->value,
                'fields' => [],
                'defaults' => SetupAxes::recipeDefaults('idp'),
            ],
        ];

        return array_map(function (array $mode): array {
            $required = Edition::from($mode['edition']);
            $mode['available'] = $this->license->requires($required);
            $mode['upgrade'] = $mode['available'] ? null : $required->value;

            return $mode;
        }, $catalog);
    }

    /** @param array<string, mixed> $input */
    public function preview(array $input): array
    {
        $mode = $this->requireMode($input);
        $params = SetupAxes::resolve($mode['id'], $this->normalizeParams($input));
        $this->assertWhoLicensed($params);
        $this->assertPasskeysLicensed($params);
        $actions = $this->buildActions($mode, $params, false);

        return [
            'mode' => $mode['id'],
            'recipe' => $mode['id'],
            'label' => $mode['label'],
            'composed_label' => SetupAxes::composedLabel($params, (string) $mode['label']),
            'who' => $params['who'],
            'posture' => $params['posture'],
            'actions' => $actions,
            'setup_policy_id' => (int) get_option('wpapm_setup_policy_id', 0) ?: null,
            'note' => __('No existing policies will be deleted. A setup-generated policy will be created or updated.', 'ncdlabs-site-access-policies'),
        ];
    }

    /** @param array<string, mixed> $input */
    public function apply(array $input): array
    {
        $mode = $this->requireMode($input);
        if (! $mode['available']) {
            $message = sprintf(
                /* translators: %s: Premium tier (Pro/Agency/Enterprise) */
                __('This setup option needs the Premium companion (%s).', 'ncdlabs-site-access-policies'),
                ucfirst((string) $mode['edition'])
            );
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message is not HTML output
            throw new \RuntimeException($message);
        }

        $params = SetupAxes::resolve($mode['id'], $this->normalizeParams($input));
        $this->assertWhoLicensed($params);
        $this->assertPasskeysLicensed($params);
        SetupAxes::validateForApply($params);
        $this->buildActions($mode, $params, true);

        if (array_key_exists('ncdlabs_admin_menu', $input)) {
            $folder = $input['ncdlabs_admin_menu'];
            $enabled = is_array($folder)
                ? ! empty($folder['enabled'])
                : (bool) $folder;
            NcdLabsAdminMenu::setCreateEnabled($enabled);
        }

        update_option('wpapm_setup_mode', $mode['id']);
        update_option('wpapm_onboarding', false);

        $this->audit->log('setup_wizard_applied', [
            'result' => 'ok',
            'mode' => $mode['id'],
            'recipe' => $mode['id'],
            'who' => $params['who'],
            'posture' => $params['posture'],
            'scope_type' => $params['scope_type'],
            'policy_id' => (int) get_option('wpapm_setup_policy_id', 0) ?: null,
        ]);

        $this->reviewPrompt->markSuccess();

        return [
            'mode' => $mode['id'],
            'recipe' => $mode['id'],
            'who' => $params['who'],
            'posture' => $params['posture'],
            'setup_policy_id' => (int) get_option('wpapm_setup_policy_id', 0) ?: null,
            'onboarding' => false,
            'message' => __('Setup applied successfully.', 'ncdlabs-site-access-policies'),
        ];
    }

    public function skip(): array
    {
        update_option('wpapm_onboarding', false);
        $this->audit->log('setup_wizard_skipped', ['result' => 'ok']);

        return [
            'onboarding' => false,
            'message' => __('Setup skipped. You can re-run it anytime from Settings.', 'ncdlabs-site-access-policies'),
        ];
    }

    /** @param array<string, mixed> $input */
    private function requireMode(array $input): array
    {
        $id = sanitize_key((string) ($input['recipe'] ?? $input['mode'] ?? ''));
        foreach ($this->recipes() as $mode) {
            if ($mode['id'] === $id) {
                return $mode;
            }
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message is not HTML output
        throw new \InvalidArgumentException(__('Unknown setup mode.', 'ncdlabs-site-access-policies'));
    }

    /** @param array<string, mixed> $params */
    private function assertWhoLicensed(array $params): void
    {
        $who = (string) ($params['who'] ?? '');
        $required = SetupAxes::whoEdition($who);
        if ($required === Edition::Free) {
            return;
        }
        if (! $this->license->requires($required)) {
            $message = sprintf(
                /* translators: %s: Premium tier (Pro/Agency/Enterprise) */
                __('This access style needs the Premium companion (%s).', 'ncdlabs-site-access-policies'),
                ucfirst($required->value)
            );
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message is not HTML output
            throw new \RuntimeException($message);
        }
    }

    /** @param array<string, mixed> $params */
    private function assertPasskeysLicensed(array $params): void
    {
        $wantsPasskey = ! empty($params['include_passkey'])
            || in_array('passkey', (array) ($params['auth_methods'] ?? []), true);
        if (! $wantsPasskey) {
            return;
        }
        if (AddonRegistry::instance()->has('passkeys')) {
            return;
        }
        $message = sprintf(
            /* translators: %s: Premium tier (Pro/Agency/Enterprise) */
            __('Passkeys need the Premium companion (%s).', 'ncdlabs-site-access-policies'),
            ucfirst(Edition::Pro->value)
        );
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message is not HTML output
        throw new \RuntimeException($message);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    private function normalizeParams(array $input): array
    {
        $methods = $input['auth_methods'] ?? [];
        if (! is_array($methods)) {
            $methods = [];
        }
        $methods = array_values(array_intersect(
            array_map('sanitize_key', $methods),
            ['password', 'passkey', 'wordpress_login']
        ));
        if (! AddonRegistry::instance()->has('passkeys')) {
            $methods = array_values(array_filter($methods, static fn (string $method): bool => $method !== 'passkey'));
        }

        $roles = $input['roles'] ?? [];
        if (is_string($roles)) {
            $roles = array_filter(array_map('trim', explode(',', $roles)));
        }
        if (! is_array($roles)) {
            $roles = [];
        }
        $roles = array_values(array_map('sanitize_key', $roles));

        $userIds = $input['user_ids'] ?? [];
        if (! is_array($userIds)) {
            $userIds = [];
        }
        $userIds = array_values(array_filter(array_map('intval', $userIds)));

        $accessStyle = sanitize_key((string) ($input['access_style'] ?? ''));
        if ($accessStyle !== '' && ! in_array($accessStyle, ['gate', 'staff', 'roles', 'users'], true)) {
            $accessStyle = '';
        }

        $who = sanitize_key((string) ($input['who'] ?? ''));
        if ($who !== '' && ! in_array($who, SetupAxes::WHO_VALUES, true)) {
            $who = '';
        }

        $posture = sanitize_key((string) ($input['posture'] ?? ''));
        if ($posture !== '' && ! in_array($posture, SetupAxes::POSTURE_VALUES, true)) {
            $posture = '';
        }

        $idp = $input['idp'] ?? null;

        return [
            'auth_methods' => $methods,
            'auth_mode' => in_array(($input['auth_mode'] ?? 'any'), ['any', 'all', 'one'], true)
                ? (string) $input['auth_mode']
                : 'any',
            'scope_type' => sanitize_key((string) ($input['scope_type'] ?? '')),
            'scope_value' => sanitize_text_field((string) ($input['scope_value'] ?? '')),
            'roles' => $roles,
            'user_ids' => $userIds,
            'password' => (string) ($input['password'] ?? ''),
            'include_passkey' => AddonRegistry::instance()->has('passkeys') && ! empty($input['include_passkey']),
            'deny_default' => ! empty($input['deny_default']),
            'global_observe' => ! empty($input['global_observe']),
            'session_duration' => max(300, (int) ($input['session_duration'] ?? 86400)),
            'idle_timeout' => max(60, (int) ($input['idle_timeout'] ?? 3600)),
            'access_style' => $accessStyle,
            'who' => $who,
            'posture' => $posture,
            'email_domain' => strtolower(sanitize_text_field((string) ($input['email_domain'] ?? ''))),
            'email_mode' => (($input['email_mode'] ?? 'existing_only') === 'create') ? 'create' : 'existing_only',
            'group_name' => sanitize_text_field((string) ($input['group_name'] ?? 'Setup Group')),
            'authz_mode' => sanitize_key((string) ($input['authz_mode'] ?? '')),
            'login_url' => sanitize_text_field((string) ($input['login_url'] ?? '')),
            'idp' => is_array($idp) ? $idp : null,
        ];
    }

    /**
     * @param array<string, mixed> $mode
     * @param array<string, mixed> $params resolved axes
     * @return list<array{type: string, summary: string, detail?: string}>
     */
    private function buildActions(array $mode, array $params, bool $execute): array
    {
        $actions = [];
        $who = (string) $params['who'];
        $posture = (string) $params['posture'];

        if ($who === 'idp' || $mode['id'] === 'idp') {
            $actions[] = [
                'type' => 'idp_prompt',
                'summary' => __('Save Identity Provider credentials under Settings → Enterprise after setup.', 'ncdlabs-site-access-policies'),
            ];
            if ($execute) {
                update_option('wpapm_setup_mode', 'idp');
                update_option('wpapm_onboarding', false);
                $draft = is_array($params['idp'] ?? null) ? $params['idp'] : [];
                if (! empty($draft['provider_id']) && is_array($draft['config'] ?? null)) {
                    try {
                        \WPAccessPolicyManager\wpapm_container()
                            ->get(\WPAccessPolicyManager\Enterprise\IdentityProviderRegistry::class)
                            ->saveProvider((string) $draft['provider_id'], $draft['config']);
                        $actions[] = [
                            'type' => 'idp_saved',
                            'summary' => __('Identity Provider configuration saved.', 'ncdlabs-site-access-policies'),
                        ];
                    } catch (\Throwable $e) {
                        $summary = $e instanceof \InvalidArgumentException
                            || $e instanceof \WPAccessPolicyManager\Support\FeatureUnavailableException
                            ? $e->getMessage()
                            : __('Could not save the Identity Provider configuration.', 'ncdlabs-site-access-policies');
                        $actions[] = ['type' => 'idp_error', 'summary' => $summary];
                    }
                }
            }

            return $actions;
        }

        if ($posture === 'observe' && $who === 'none') {
            $actions[] = [
                'type' => 'option',
                'summary' => __('Enable global observe mode (audit without blocking).', 'ncdlabs-site-access-policies'),
            ];
            if ($execute) {
                update_option('wpapm_global_observe', true);
            }

            return $actions;
        }

        $policyPayload = SetupAxes::policyPayload($mode['id'], $params);
        $existingId = (int) get_option('wpapm_setup_policy_id', 0);
        $existing = $existingId > 0 ? $this->policies->find($existingId) : null;

        $actions[] = [
            'type' => 'policy',
            'summary' => $existing
                ? sprintf(
                    /* translators: %s: policy name */
                    __('Update setup policy “%s”.', 'ncdlabs-site-access-policies'),
                    (string) $existing['name']
                )
                : sprintf(
                    /* translators: %s: policy name */
                    __('Create enabled policy “%s”.', 'ncdlabs-site-access-policies'),
                    (string) $policyPayload['name']
                ),
            'detail' => sprintf(
                '%s · %s · who=%s · posture=%s · authz=%s',
                (string) $policyPayload['scope_type'],
                implode(', ', $policyPayload['auth_methods'] ?: ['(none)']),
                $who,
                $posture,
                (string) ($policyPayload['authz']['mode'] ?? 'default_deny')
            ),
        ];

        if ($execute) {
            if ($existing) {
                $policy = $this->policies->update($existingId, array_merge($policyPayload, [
                    'change_notes' => 'Setup wizard apply',
                ]));
            } else {
                $policy = $this->policies->create($policyPayload);
                if (! empty($policy['id'])) {
                    update_option('wpapm_setup_policy_id', (int) $policy['id']);
                }
            }
            $policyId = (int) ($policy['id'] ?? $existingId);
        } else {
            $policyId = $existingId;
        }

        if (in_array('password', $policyPayload['auth_methods'], true) && $params['password'] !== '') {
            $actions[] = [
                'type' => 'password',
                'summary' => __('Create a vault password and assign it to this setup policy (optional).', 'ncdlabs-site-access-policies'),
            ];
            if ($execute && $policyId > 0) {
                $this->passwords->create([
                    'name' => 'Setup password',
                    'password' => $params['password'],
                    'status' => 'enabled',
                    'policy_ids' => [$policyId],
                ]);
            }
        } elseif (in_array('password', $policyPayload['auth_methods'], true) && $params['password'] === '') {
            $actions[] = [
                'type' => 'password_deferred',
                'summary' => __('Optionally assign a vault password under Passwords or in the policy editor.', 'ncdlabs-site-access-policies'),
            ];
        }

        if ($who === 'users' && $params['user_ids'] !== []) {
            $actions[] = [
                'type' => 'users',
                'summary' => sprintf(
                    /* translators: %d: user count */
                    __('Authorize %d WordPress user(s).', 'ncdlabs-site-access-policies'),
                    count($params['user_ids'])
                ),
            ];
            if ($execute) {
                foreach ($params['user_ids'] as $userId) {
                    $this->authorization->authorizeUser($userId);
                }
            }
        }

        if ($who === 'email_domain') {
            $domain = ltrim($params['email_domain'], '@');
            $actions[] = [
                'type' => 'email_domain',
                'summary' => sprintf(
                    /* translators: 1: domain 2: mode */
                    __('Add email domain @%1$s (%2$s).', 'ncdlabs-site-access-policies'),
                    $domain !== '' ? $domain : 'example.com',
                    $params['email_mode']
                ),
            ];
            if ($execute) {
                if ($domain === '') {
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message is not HTML output
                    throw new \InvalidArgumentException(__('Enter an email domain.', 'ncdlabs-site-access-policies'));
                }
                $this->emailDomains->create([
                    'domain' => $domain,
                    'mode' => $params['email_mode'],
                    'status' => 'enabled',
                ]);
            }
        }

        if ($who === 'access_groups') {
            $actions[] = [
                'type' => 'group',
                'summary' => sprintf(
                    /* translators: %s: group name */
                    __('Create Access Group “%s” and attach it to the policy.', 'ncdlabs-site-access-policies'),
                    $params['group_name']
                ),
            ];
            if ($execute) {
                $group = $this->groups->create([
                    'name' => $params['group_name'] !== '' ? $params['group_name'] : 'Setup Group',
                    'status' => 'enabled',
                    'members' => [],
                ]);
                $groupId = (int) ($group['id'] ?? 0);
                if ($groupId > 0 && $policyId > 0) {
                    $policy = $this->policies->find($policyId);
                    if ($policy) {
                        // Rebuild from legacy fields so access_groups enter the v2 tree
                        // (normalizeAuthz ignores legacy keys when version/tree already present).
                        $this->policies->update($policyId, [
                            'authz' => AuthzTree::normalizeAuthz([
                                'mode' => 'default_deny',
                                'access_groups' => [$groupId],
                            ]),
                            'change_notes' => 'Setup wizard attach group',
                        ]);
                    }
                }
            }
        }

        if ($posture === 'lockdown') {
            $actions[] = [
                'type' => 'default_policy',
                'summary' => __('Set Default Policy action to Deny for unmatched requests.', 'ncdlabs-site-access-policies'),
            ];
            if ($execute) {
                $this->setDefaultAction('deny');
            }
        }

        if ($posture === 'observe' || (! empty($params['global_observe']) && $who !== 'none')) {
            $actions[] = [
                'type' => 'option',
                'summary' => __('Enable global observe mode.', 'ncdlabs-site-access-policies'),
            ];
            if ($execute) {
                update_option('wpapm_global_observe', true);
            }
        }

        return $actions;
    }

    private function setDefaultAction(string $action): void
    {
        foreach ($this->policies->all() as $policy) {
            if (empty($policy['is_default'])) {
                continue;
            }
            $behavior = $policy['behavior'] ?? [];
            $behavior['default_action'] = $action === 'deny' ? 'deny' : 'allow';
            $this->policies->update((int) $policy['id'], [
                'behavior' => $behavior,
                'change_notes' => 'Setup wizard default action',
            ]);
            break;
        }
    }
}
