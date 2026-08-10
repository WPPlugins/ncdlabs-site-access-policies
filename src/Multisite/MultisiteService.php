<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Multisite;

use WPAccessPolicyManager\Support\FeatureUnavailableException;

/**
 * Free: inventory + super-admin bypass. Templates / white-label are Premium (Agency).
 */
class MultisiteService
{
    public function isNetworkActive(): bool
    {
        return is_multisite() && function_exists('is_plugin_active_for_network')
            && is_plugin_active_for_network(WPAPM_PLUGIN_BASENAME);
    }

    public function superAdminBypassEnabled(): bool
    {
        return (bool) get_site_option('wpapm_super_admin_bypass', true);
    }

    public function shouldBypass(): bool
    {
        if (! is_multisite() || ! is_super_admin()) {
            return false;
        }

        return $this->superAdminBypassEnabled();
    }

    public function templates(): array
    {
        return [];
    }

    public function saveTemplate(array $template): array
    {
        unset($template);
        throw new FeatureUnavailableException('agency', 'policy_templates');
    }

    public function deleteTemplate(string $id): bool
    {
        unset($id);
        throw new FeatureUnavailableException('agency', 'policy_templates');
    }

    public function applyTemplate(string $templateId, ?int $blogId = null): array
    {
        unset($templateId, $blogId);
        throw new FeatureUnavailableException('agency', 'policy_templates');
    }

    public function whiteLabel(): array
    {
        return ['enabled' => false];
    }

    public function saveWhiteLabel(array $data): array
    {
        unset($data);
        throw new FeatureUnavailableException('agency', 'white_label');
    }

    /** @return list<array{blog_id:int,name:string,url:string}> */
    public function inventory(): array
    {
        if (! is_multisite()) {
            return [[
                'blog_id' => get_current_blog_id(),
                'name' => (string) get_bloginfo('name'),
                'url' => home_url('/'),
            ]];
        }

        // Network-wide inventory requires network admin (site admins see current site only).
        if (! current_user_can('manage_network') && ! (function_exists('is_super_admin') && is_super_admin())) {
            return [[
                'blog_id' => get_current_blog_id(),
                'name' => (string) get_bloginfo('name'),
                'url' => home_url('/'),
            ]];
        }

        $sites = get_sites(['number' => 500]);
        $out = [];
        foreach ($sites as $site) {
            $id = (int) $site->blog_id;
            $out[] = [
                'blog_id' => $id,
                'name' => (string) get_blog_option($id, 'blogname'),
                'url' => (string) get_site_url($id),
            ];
        }

        return $out;
    }

    public function siteLicenseUsage(): array
    {
        $sites = is_multisite() ? (int) get_blog_count() : 1;

        return [
            'sites_in_use' => $sites,
            'sites_allowed' => null,
            'within_limit' => true,
            'note' => 'Site limits are enforced by your ncdLabs purchase, not the Free plugin.',
        ];
    }
}
