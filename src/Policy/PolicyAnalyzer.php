<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Policy;

use WPAccessPolicyManager\Authorization\AuthzTree;

final class PolicyAnalyzer
{
    public function __construct(private readonly PolicyListSource $policies)
    {
    }

    public function analyze(): array
    {
        $all = $this->policies->all();
        $errors = [];
        $warnings = [];
        $matcher = new ScopeMatcher();

        $seenScopes = [];
        foreach ($all as $index => $policy) {
            if (! empty($policy['is_default'])) {
                continue;
            }

            $validation = $matcher->validate($policy['scope_type'], $policy['scope_value']);
            foreach ($validation as $error) {
                $errors[] = [
                    'policy_id' => $policy['id'],
                    'code' => 'invalid_scope',
                    'message' => $error,
                ];
            }

            $key = $policy['scope_type'] . '|' . $policy['scope_value'];
            if (isset($seenScopes[$key])) {
                $warnings[] = [
                    'policy_id' => $policy['id'],
                    'code' => 'duplicate_scope',
                    /* translators: %d: value */
                    'message' => sprintf(__('Duplicate scope with policy #%d', 'ncdlabs-site-access-policies'), (int) $seenScopes[$key]),
                ];
            }
            $seenScopes[$key] = $policy['id'];

            if ($policy['status'] === 'enabled' && empty($policy['auth_methods']) && ($policy['authz']['mode'] ?? '') !== 'allow_all') {
                $tree = AuthzTree::normalizeAuthz(is_array($policy['authz'] ?? null) ? $policy['authz'] : []);
                $isAllowAll = (($tree['tree']['op'] ?? '') === 'pred' && ($tree['tree']['type'] ?? '') === AuthzTree::PRED_ALLOW_ALL);
                if (! $isAllowAll && ($policy['behavior']['default_action'] ?? '') !== 'deny') {
                    $warnings[] = [
                        'policy_id' => $policy['id'],
                        'code' => 'missing_authentication',
                        'message' => __('Enabled policy has no authentication methods.', 'ncdlabs-site-access-policies'),
                    ];
                }
            }

            $authz = AuthzTree::normalizeAuthz(is_array($policy['authz'] ?? null) ? $policy['authz'] : []);
            $methods = is_array($policy['auth_methods'] ?? null) ? array_map('strval', $policy['auth_methods']) : [];
            foreach (AuthzTree::validate($authz['tree'], $methods) as $msg) {
                $errors[] = [
                    'policy_id' => $policy['id'],
                    'code' => 'invalid_authz_tree',
                    'message' => $msg,
                ];
            }

            if (
                ($policy['status'] ?? '') === 'enabled'
                && in_array('password', $methods, true)
                && empty($policy['password_id'])
            ) {
                $warnings[] = [
                    'policy_id' => $policy['id'],
                    'code' => 'missing_password',
                    'message' => __('Password authentication is enabled but no vault password is assigned (optional until needed).', 'ncdlabs-site-access-policies'),
                ];
            }

            $redirect = (string) (($policy['behavior']['redirect'] ?? '') ?: '');
            if ($redirect !== '' && $this->isOpenOrLoopRedirect($redirect, $policy)) {
                $errors[] = [
                    'policy_id' => $policy['id'],
                    'code' => 'invalid_redirect',
                    'message' => __('Redirect destination is invalid or may loop.', 'ncdlabs-site-access-policies'),
                ];
            }

            if (
                ($policy['status'] ?? '') === 'enabled'
                && in_array('wordpress_login', $methods, true)
                && trim((string) (($policy['behavior']['login_url'] ?? '') ?: '')) === ''
            ) {
                $warnings[] = [
                    'policy_id' => $policy['id'],
                    'code' => 'missing_login_url',
                    'message' => __(
                        'WordPress login is enabled but no login page is confirmed. Open the policy and confirm the login address to avoid redirect loops.',
                        'ncdlabs-site-access-policies'
                    ),
                ];
            }

            // Shadow detection: earlier entire_site shadows later policies.
            if ($index > 0) {
                foreach (array_slice($all, 0, $index) as $earlier) {
                    if (($earlier['status'] ?? '') !== 'enabled' || ! empty($earlier['is_default'])) {
                        continue;
                    }
                    if (($earlier['scope_type'] ?? '') === 'entire_site' && ($earlier['status'] ?? '') === 'enabled') {
                        $warnings[] = [
                            'policy_id' => $policy['id'],
                            'code' => 'shadowed',
                            /* translators: %d: value */
                            'message' => sprintf(__('May be shadowed by earlier entire-site policy #%d', 'ncdlabs-site-access-policies'), (int) $earlier['id']),
                        ];
                        break;
                    }
                }
            }
        }

        return [
            'errors' => $errors,
            'warnings' => $warnings,
            'can_activate' => $errors === [],
        ];
    }

    private function isOpenOrLoopRedirect(string $redirect, array $policy): bool
    {
        if (str_starts_with($redirect, '//')) {
            return true;
        }

        if (preg_match('#^https?://#i', $redirect)) {
            $home = wp_parse_url(home_url(), PHP_URL_HOST);
            $target = wp_parse_url($redirect, PHP_URL_HOST);
            if ($home && $target && strcasecmp((string) $home, (string) $target) !== 0) {
                return true;
            }
        }

        $path = (string) (wp_parse_url($redirect, PHP_URL_PATH) ?: $redirect);
        if (($policy['scope_type'] ?? '') === 'exact_path' && $path === ($policy['scope_value'] ?? '')) {
            return true;
        }

        return false;
    }
}
