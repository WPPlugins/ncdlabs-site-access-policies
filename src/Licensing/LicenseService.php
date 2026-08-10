<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Licensing;

use WPAccessPolicyManager\Support\AddonRegistry;

/**
 * Edition display is derived from installed companion add-ons (AddonRegistry).
 * Free never unlocks paid code via license keys (WordPress.org Guideline 5).
 * Remote license verification is not implemented — do not claim it.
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

    /**
     * @return array{
     *   edition: string,
     *   sku: ?string,
     *   verification_state: string,
     *   key_present: bool,
     *   sites_allowed: int,
     *   cloud_enabled: bool,
     *   verified: bool,
     *   features: list<string>,
     *   upgrade_url: string,
     *   distribution: string
     * }
     */
    public function status(): array
    {
        $edition = $this->edition();
        $addons = AddonRegistry::instance();
        $entitlement = $this->entitlementMeta();

        return [
            'edition' => $edition->value,
            'sku' => $entitlement['sku'],
            'verification_state' => $entitlement['verification_state'],
            'key_present' => false,
            'sites_allowed' => 1,
            'cloud_enabled' => $addons->has('cloud_client'),
            // "verified" means an explicit local entitlement configured — not remote proof.
            'verified' => $entitlement['verification_state'] !== 'unconfigured' && $edition !== Edition::Free,
            'features' => $addons->enabledFeatures(),
            'upgrade_url' => $addons->upgradeUrl($edition === Edition::Free ? 'pro' : $edition->value),
            'distribution' => 'wordpress.org-free',
        ];
    }

    /**
     * @return array{sku: ?string, verification_state: string}
     */
    private function entitlementMeta(): array
    {
        $raw = apply_filters('wpapm_premium_entitlement', [
            'sku' => null,
            'verification_state' => 'unconfigured',
            'features' => [],
        ]);

        if (! is_array($raw)) {
            return ['sku' => null, 'verification_state' => 'unconfigured'];
        }

        $state = (string) ($raw['verification_state'] ?? 'unconfigured');
        if (! in_array($state, ['unconfigured', 'explicit_config', 'development_override'], true)) {
            $state = 'unconfigured';
        }

        $sku = isset($raw['sku']) && is_string($raw['sku']) && $raw['sku'] !== ''
            ? strtolower($raw['sku'])
            : null;
        if ($sku !== null && ! in_array($sku, ['pro', 'agency', 'enterprise'], true)) {
            $sku = null;
            $state = 'unconfigured';
        }

        return [
            'sku' => $sku,
            'verification_state' => $state,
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
