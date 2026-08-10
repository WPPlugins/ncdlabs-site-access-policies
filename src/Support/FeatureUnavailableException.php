<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Support;

final class FeatureUnavailableException extends \RuntimeException
{
    public function __construct(
        public readonly string $tier,
        public readonly string $feature = '',
        ?string $message = null,
    ) {
        $tierLabel = ucfirst($tier);
        $featureLabel = $feature !== '' ? str_replace('_', ' ', $feature) : __('This feature', 'ncdlabs-site-access-policies');
        parent::__construct($message ?? sprintf(
            /* translators: 1: feature name, 2: Premium tier (Pro/Agency/Enterprise) */
            __('%1$s needs the Premium companion (%2$s).', 'ncdlabs-site-access-policies'),
            $featureLabel,
            $tierLabel
        ));
    }

    public function upgradeUrl(): string
    {
        return AddonRegistry::instance()->upgradeUrl($this->tier);
    }

    /** @return array{message: string, upgrade: string, upgrade_url: string, feature?: string} */
    public function toRestData(): array
    {
        $data = [
            'message' => $this->getMessage(),
            'upgrade' => $this->tier,
            'upgrade_url' => $this->upgradeUrl(),
        ];
        if ($this->feature !== '') {
            $data['feature'] = $this->feature;
        }

        return $data;
    }
}
