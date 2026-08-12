<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Policy;

use WPAccessPolicyManager\Authorization\AuthzTree;
use WPAccessPolicyManager\Recovery\RecoveryService;
use WPAccessPolicyManager\Support\AddonRegistry;

/**
 * Shared policy payload validation for create, update, and import.
 */
final class PolicyValidator
{
    public function __construct(
        private readonly ScopeMatcher $matcher,
        private readonly RecoveryService $recovery,
    ) {
    }

    /**
     * @return list<string>
     */
    public function validate(array $data, bool $isDefault = false): array
    {
        $errors = [];

        if (! $isDefault) {
            $scopeType = (string) ($data['scope_type'] ?? '');
            $scopeValue = (string) ($data['scope_value'] ?? '');
            $errors = array_merge($errors, $this->matcher->validate($scopeType, $scopeValue));
            $errors = array_merge($errors, $this->recovery->validatePolicySafety($data));
        }

        $redirect = (string) (($data['behavior']['redirect'] ?? '') ?: '');
        if ($redirect !== '') {
            $safe = wp_validate_redirect($redirect, false);
            if ($safe === false || $safe === '') {
                $errors[] = __('Redirect destination is invalid or open.', 'ncdlabs-site-access-policies');
            }
        }

        $loginUrl = trim((string) (($data['behavior']['login_url'] ?? '') ?: ''));
        if ($loginUrl !== '' && ! \WPAccessPolicyManager\Support\LoginUrl::isValid($loginUrl)) {
            $errors[] = __('Login page address must be a path or same-site URL.', 'ncdlabs-site-access-policies');
        }

        $status = (string) ($data['status'] ?? 'draft');
        $allowedStatuses = ['draft', 'enabled', 'disabled', 'scheduled', 'expired', 'observe-only'];
        if (! in_array($status, $allowedStatuses, true)) {
            $errors[] = __('Invalid policy status.', 'ncdlabs-site-access-policies');
        }

        $authz = is_array($data['authz'] ?? null) ? $data['authz'] : [];
        $normalized = AuthzTree::normalizeAuthz($authz);
        $methods = is_array($data['auth_methods'] ?? null) ? array_map('strval', $data['auth_methods']) : [];
        // Validate the same method set Persistence will store (identity auto-inject).
        $methods = AuthzTree::ensureAuthMethodsForIdentity($methods, $normalized);
        $errors = array_merge($errors, AuthzTree::validate($normalized['tree'], $methods));
        $errors = array_merge($errors, $this->validateAuthMode($data, $methods));
        $errors = array_merge($errors, $this->validatePremiumFeatures($methods, $normalized['tree']));
        $errors = array_merge($errors, $this->validateSchedule($data));

        return array_values(array_unique($errors));
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string> $methods
     * @return list<string>
     */
    private function validateAuthMode(array $data, array $methods): array
    {
        $errors = [];
        $authMode = (string) ($data['auth_mode'] ?? 'any');
        if ($authMode === 'one') {
            $authMode = 'any';
        }
        if (! in_array($authMode, ['any', 'all'], true)) {
            $errors[] = __('Invalid authentication mode.', 'ncdlabs-site-access-policies');

            return $errors;
        }

        $known = [
            'password',
            'passkey',
            'wordpress_login',
            'verified_email',
            'email',
            'idp',
            'oidc',
            'saml',
            'sso',
        ];
        foreach ($methods as $method) {
            if (! in_array($method, $known, true)) {
                $errors[] = sprintf(
                    /* translators: %s: auth method id */
                    __('Unknown authentication method: %s', 'ncdlabs-site-access-policies'),
                    $method
                );
            }
        }

        if ($authMode === 'all') {
            if ($methods === []) {
                $errors[] = __('auth_mode=all requires an explicit list of authentication methods.', 'ncdlabs-site-access-policies');
            }
            // Combinations that cannot be completed on the challenge surface.
            $hasIdpFamily = (bool) array_intersect($methods, ['idp', 'oidc', 'saml', 'sso']);
            $hasOidcAndSaml = in_array('oidc', $methods, true) && in_array('saml', $methods, true);
            if ($hasOidcAndSaml && ! in_array('idp', $methods, true)) {
                $errors[] = __('Use a single Identity Provider method (idp), not both oidc and saml under auth_mode=all.', 'ncdlabs-site-access-policies');
            }
            unset($hasIdpFamily);
        }

        return $errors;
    }

    /**
     * @param list<string> $methods
     * @param array<string, mixed> $tree
     * @return list<string>
     */
    private function validatePremiumFeatures(array $methods, array $tree): array
    {
        $errors = [];
        $addons = AddonRegistry::instance();

        if (in_array('passkey', $methods, true) && ! $addons->has('passkeys')) {
            $errors[] = __('Passkeys need the Premium companion (Pro).', 'ncdlabs-site-access-policies');
        }

        if (
            in_array(AuthzTree::PRED_PASSKEY_HOLDER, AuthzTree::collectPredTypes($tree), true)
            && ! $addons->has('passkeys')
        ) {
            $errors[] = __('Passkey holder authorization needs the Premium companion (Pro).', 'ncdlabs-site-access-policies');
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $data
     * @return list<string>
     */
    private function validateSchedule(array $data): array
    {
        $errors = [];
        $startsRaw = $data['starts_at'] ?? null;
        $endsRaw = $data['ends_at'] ?? null;
        $starts = is_string($startsRaw) ? trim($startsRaw) : '';
        $ends = is_string($endsRaw) ? trim($endsRaw) : '';

        $startTs = null;
        $endTs = null;
        if ($starts !== '') {
            $startTs = strtotime($starts);
            if ($startTs === false) {
                $errors[] = __('starts_at must be a valid datetime (UTC).', 'ncdlabs-site-access-policies');
            }
        }
        if ($ends !== '') {
            $endTs = strtotime($ends);
            if ($endTs === false) {
                $errors[] = __('ends_at must be a valid datetime (UTC).', 'ncdlabs-site-access-policies');
            }
        }
        if ($startTs !== null && $endTs !== null && $startTs !== false && $endTs !== false && $startTs >= $endTs) {
            $errors[] = __('starts_at must be earlier than ends_at.', 'ncdlabs-site-access-policies');
        }

        $status = (string) ($data['status'] ?? 'draft');
        if ($status === 'scheduled' && $starts === '' && $ends === '') {
            $errors[] = __('Scheduled policies require starts_at and/or ends_at.', 'ncdlabs-site-access-policies');
        }

        return $errors;
    }
}
