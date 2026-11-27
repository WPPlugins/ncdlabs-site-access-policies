<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Appearance;

use WPAccessPolicyManager\Support\FeatureUnavailableException;

/**
 * Free: default challenge appearance only. Custom profiles are Premium.
 */
class AppearanceService
{
    public function defaults(): array
    {
        return [
            'login_title' => __('Protected site', 'ncdlabs-site-access-policies'),
            'welcome_text' => __('Authenticate to continue.', 'ncdlabs-site-access-policies'),
            'denied_text' => __('You are not authorized to view this resource.', 'ncdlabs-site-access-policies'),
            'support_contact' => '',
            'footer_text' => '',
        ];
    }

    public function listProfiles(): array
    {
        return [['id' => 0, 'name' => __('Default', 'ncdlabs-site-access-policies'), 'config' => $this->defaults()]];
    }

    public function getProfile(int $id): array
    {
        if ($id <= 0) {
            return ['id' => 0, 'name' => __('Default', 'ncdlabs-site-access-policies'), 'config' => $this->defaults()];
        }

        foreach ($this->listProfiles() as $profile) {
            if ((int) ($profile['id'] ?? 0) === $id) {
                return $profile;
            }
        }

        return ['id' => 0, 'name' => __('Default', 'ncdlabs-site-access-policies'), 'config' => $this->defaults()];
    }

    public function saveProfile(array $data): array
    {
        unset($data);
        throw new FeatureUnavailableException('pro', 'appearance_profiles');
    }
}
