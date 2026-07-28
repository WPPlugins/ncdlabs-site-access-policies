<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Licensing;

use WPAccessPolicyManager\Support\AddonRegistry;

/**
 * Edition display is derived from installed companion add-ons (AddonRegistry).
 * Free never unlocks paid code via license keys (WordPress.org Guideline 5).
 */
final class LicenseService
{
    public const OPTION_KEY = 'wpapm_license';

    public function edition(): Edition
    {
        $fromAddons = AddonRegistry::instance()->activeEdition();
        $resolved = apply_filters('wpapm_edition', $fromAddons, '');

        return Edition::tryFrom((string) $resolved) ?? Edition::Free;
    }

    public function requires(Edition $required): bool
    {
        return $this->edition()->atLeast($required);
    }

    public function status(): array
    {
        $edition = $this->edition();
        $addons = AddonRegistry::instance();

        return [
            'edition' => $edition->value,
            'key_present' => false,
            'sites_allowed' => 1,
            'cloud_enabled' => $addons->has('cloud_client'),
            'verified' => $edition !== Edition::Free,
            'features' => $addons->enabledFeatures(),
            'upgrade_url' => $addons->upgradeUrl($edition === Edition::Free ? 'pro' : $edition->value),
            'distribution' => 'wordpress.org-free',
        ];
    }

    /**
     * Free plugin does not accept license keys. Premium companion handles commerce.
     *
     * @param array<string, mixed> $data
     */
    public function save(array $data): void
    {
        // Intentionally no-op for Free — keys are not used to unlock in-tree code.
        unset($data);
        delete_option(self::OPTION_KEY);
    }
}
