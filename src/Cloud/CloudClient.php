<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Cloud;

use WPAccessPolicyManager\Support\FeatureUnavailableException;
use WPAccessPolicyManager\Support\OutboundUrlValidator;

/**
 * Free stub — Cloud client ships in Premium (Agency).
 */
class CloudClient
{
    public function __construct(
        protected readonly OutboundUrlValidator $urls,
    ) {
    }

    public function settings(): array
    {
        return [
            'base_url' => '',
            'token_present' => false,
            'enabled' => false,
        ];
    }

    public function saveSettings(array $data): array
    {
        unset($data);
        throw new FeatureUnavailableException('agency', 'cloud_client');
    }

    public function status(): array
    {
        return [
            'enabled' => false,
            'connected' => false,
            'settings' => $this->settings(),
            'health' => null,
            'features' => [],
            'forbidden_payloads' => ['password_hashes', 'private_keys', 'passwords'],
            'agency_required' => true,
            'upgrade_url' => \WPAccessPolicyManager\Support\AddonRegistry::instance()->upgradeUrl('agency'),
        ];
    }

    public function backupPolicies(array $policies): array
    {
        unset($policies);

        return ['ok' => false, 'reason' => 'cloud_unavailable'];
    }
}
