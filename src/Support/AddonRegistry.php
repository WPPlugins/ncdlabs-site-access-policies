<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Support;

/**
 * Free plugin discovers paid capabilities only when companion plugins register them.
 * WordPress.org Free zip never unlocks features via license keys.
 */
final class AddonRegistry
{
    public const DEFAULT_UPGRADE_URL = 'https://ncdlabs.com/ncdlabs-site-access-policies/learn-more/';

    /** @var array<string, true> */
    private array $features = [];

    private static ?self $instance = null;

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    /** @internal tests */
    public static function reset(): void
    {
        self::$instance = null;
    }

    public function register(string $feature): void
    {
        $feature = sanitize_key($feature);
        if ($feature !== '') {
            $this->features[$feature] = true;
        }
    }

    /** @param list<string> $features */
    public function registerMany(array $features): void
    {
        foreach ($features as $feature) {
            $this->register((string) $feature);
        }
    }

    public function has(string $feature): bool
    {
        $feature = sanitize_key($feature);
        $allowed = apply_filters('wpapm_available_features', $this->features);

        return is_array($allowed) && ! empty($allowed[$feature]);
    }

    /**
     * @throws FeatureUnavailableException
     */
    public function require(string $feature, string $tier): void
    {
        if (! $this->has($feature)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message is not HTML output
            throw new FeatureUnavailableException($tier, $feature);
        }
    }

    public function upgradeUrl(string $tier = ''): string
    {
        $url = (string) apply_filters('wpapm_upgrade_url', self::DEFAULT_UPGRADE_URL, $tier);
        if ($tier !== '' && ! str_contains($url, 'tier=')) {
            $url = add_query_arg('tier', sanitize_key($tier), $url);
        }

        return esc_url_raw($url) ?: self::DEFAULT_UPGRADE_URL;
    }

    /**
     * Highest paid tier implied by registered features (display / diagnostics only).
     *
     * @return 'free'|'pro'|'agency'|'enterprise'
     */
    public function activeEdition(): string
    {
        $enterprise = ['identity_providers', 'scim', 'siem', 'compliance'];
        $agency = ['policy_templates', 'white_label', 'cloud_client'];
        $pro = [
            'access_groups',
            'email_domains',
            'verified_email',
            'appearance_profiles',
            'advanced_notifications',
            'full_import_export',
            'passkeys',
        ];

        foreach ($enterprise as $f) {
            if ($this->has($f)) {
                return 'enterprise';
            }
        }
        foreach ($agency as $f) {
            if ($this->has($f)) {
                return 'agency';
            }
        }
        foreach ($pro as $f) {
            if ($this->has($f)) {
                return 'pro';
            }
        }

        return 'free';
    }

    /** @return list<string> */
    public function enabledFeatures(): array
    {
        return array_keys(array_filter(
            (array) apply_filters('wpapm_available_features', $this->features)
        ));
    }
}
