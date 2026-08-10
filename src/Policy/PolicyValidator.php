<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Policy;

use WPAccessPolicyManager\Authorization\AuthzTree;
use WPAccessPolicyManager\Recovery\RecoveryService;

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

        $status = (string) ($data['status'] ?? 'draft');
        $allowedStatuses = ['draft', 'enabled', 'disabled', 'scheduled', 'expired', 'observe-only'];
        if (! in_array($status, $allowedStatuses, true)) {
            $errors[] = __('Invalid policy status.', 'ncdlabs-site-access-policies');
        }

        $authz = is_array($data['authz'] ?? null) ? $data['authz'] : [];
        $normalized = AuthzTree::normalizeAuthz($authz);
        $methods = is_array($data['auth_methods'] ?? null) ? array_map('strval', $data['auth_methods']) : [];
        $errors = array_merge($errors, AuthzTree::validate($normalized['tree'], $methods));

        return array_values(array_unique($errors));
    }
}
