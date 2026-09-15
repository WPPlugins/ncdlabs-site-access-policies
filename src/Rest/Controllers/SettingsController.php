<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Rest\Controllers;

use WP_REST_Request;
use WP_REST_Response;
use WPAccessPolicyManager\Appearance\AppearanceService;
use WPAccessPolicyManager\Audit\AuditService;
use WPAccessPolicyManager\Cloud\CloudClient;
use WPAccessPolicyManager\ImportExport\ImportExportService;
use WPAccessPolicyManager\Licensing\LicenseService;
use WPAccessPolicyManager\Multisite\MultisiteService;
use WPAccessPolicyManager\Notifications\NotificationService;
use WPAccessPolicyManager\Policy\PolicyRepository;
use WPAccessPolicyManager\Support\NcdLabsAdminMenu;
use WPAccessPolicyManager\Support\SettingsSanitizer;

final class SettingsController extends AbstractRestController
{
    public function license(): WP_REST_Response
    {
        return new WP_REST_Response($this->container->get(LicenseService::class)->status());
    }
    public function saveLicense(WP_REST_Request $request): WP_REST_Response
    {
        $this->container->get(LicenseService::class)->save($request->get_json_params() ?: []);

        return new WP_REST_Response($this->container->get(LicenseService::class)->status());
    }
    public function settings(): WP_REST_Response
    {
        return new WP_REST_Response([
            'settings' => get_option('wpapm_settings', []),
            'global_observe' => (bool) get_option('wpapm_global_observe', false),
            'audit_retention_days' => (int) get_option('wpapm_audit_retention_days', 30),
            'uninstall_mode' => (string) get_option('wpapm_uninstall_mode', 'preserve'),
            'policy_ui' => (string) get_option('wpapm_policy_ui', 'simple'),
            'onboarding' => (bool) get_option('wpapm_onboarding', false),
            'setup_mode' => (string) get_option('wpapm_setup_mode', ''),
            'setup_policy_id' => (int) get_option('wpapm_setup_policy_id', 0) ?: null,
            'anonymize_ip' => (bool) get_option('wpapm_anonymize_ip', false),
            'welcome_seen' => (bool) get_option('wpapm_welcome_seen', false),
            'pepper_guidance' => (bool) get_option('wpapm_pepper_guidance', true),
            'ncdlabs_admin_menu' => NcdLabsAdminMenu::adminConfig(),
        ]);
    }
    public function saveSettings(WP_REST_Request $request): WP_REST_Response
    {
        $data = $request->get_json_params() ?: [];
        if (isset($data['settings']) && is_array($data['settings'])) {
            $sanitizer = $this->container->get(SettingsSanitizer::class);
            $clean = $sanitizer->sanitize($data['settings']);
            $existing = get_option('wpapm_settings', []);
            if (! is_array($existing)) {
                $existing = [];
            }
            update_option('wpapm_settings', array_merge($existing, $clean));
        }
        if (array_key_exists('global_observe', $data)) {
            update_option('wpapm_global_observe', (bool) $data['global_observe']);
        }
        if (isset($data['audit_retention_days'])) {
            update_option('wpapm_audit_retention_days', max(1, (int) $data['audit_retention_days']));
        }
        if (isset($data['uninstall_mode'])) {
            $mode = sanitize_key((string) $data['uninstall_mode']);
            if (in_array($mode, ['preserve', 'complete'], true)) {
                update_option('wpapm_uninstall_mode', $mode);
            }
        }
        if (isset($data['policy_ui'])) {
            $ui = sanitize_key((string) $data['policy_ui']);
            if (in_array($ui, ['simple', 'advanced'], true)) {
                update_option('wpapm_policy_ui', $ui);
            }
        }
        if (array_key_exists('onboarding', $data)) {
            update_option('wpapm_onboarding', (bool) $data['onboarding']);
        }
        if (array_key_exists('welcome_seen', $data)) {
            update_option('wpapm_welcome_seen', (bool) $data['welcome_seen']);
        }
        if (array_key_exists('pepper_guidance', $data)) {
            update_option('wpapm_pepper_guidance', (bool) $data['pepper_guidance']);
        }
        if (array_key_exists('anonymize_ip', $data)) {
            update_option('wpapm_anonymize_ip', (bool) $data['anonymize_ip']);
        }
        if (array_key_exists('ncdlabs_admin_menu', $data)) {
            $folder = $data['ncdlabs_admin_menu'];
            $enabled = is_array($folder)
                ? ! empty($folder['enabled'])
                : (bool) $folder;
            NcdLabsAdminMenu::setCreateEnabled($enabled);
        }
        $this->container->get(AuditService::class)->log('settings_changed', ['result' => 'ok']);

        return $this->settings();
    }
    public function appearance(): WP_REST_Response
    {
        return new WP_REST_Response($this->container->get(AppearanceService::class)->listProfiles());
    }
    public function saveAppearance(WP_REST_Request $request): WP_REST_Response
    {
        try {
            return new WP_REST_Response($this->container->get(AppearanceService::class)->saveProfile($request->get_json_params() ?: []), 201);
        } catch (\Throwable $e) {
            return $this->upgradeResponse($e, 'pro');
        }
    }
    public function notifications(): WP_REST_Response
    {
        return new WP_REST_Response($this->container->get(NotificationService::class)->settings());
    }
    public function saveNotifications(WP_REST_Request $request): WP_REST_Response
    {
        return new WP_REST_Response($this->container->get(NotificationService::class)->saveSettings($request->get_json_params() ?: []));
    }
    public function exportConfig(): WP_REST_Response
    {
        return new WP_REST_Response($this->container->get(ImportExportService::class)->export(['policies', 'settings']));
    }
    public function importConfig(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $params = $request->get_json_params() ?: [];

            return new WP_REST_Response($this->container->get(ImportExportService::class)->import($params['payload'] ?? $params, (string) ($params['mode'] ?? 'merge')));
        } catch (\Throwable $e) {
            return $this->upgradeResponse($e, 'pro');
        }
    }
    public function multisite(): WP_REST_Response
    {
        /** @var MultisiteService $ms */
        $ms = $this->container->get(MultisiteService::class);

        return new WP_REST_Response([
            'is_multisite' => is_multisite(),
            'network_active' => $ms->isNetworkActive(),
            'super_admin_bypass' => $ms->superAdminBypassEnabled(),
            'templates' => $ms->templates(),
            'white_label' => $ms->whiteLabel(),
            'license_usage' => $ms->siteLicenseUsage(),
            'inventory' => $ms->inventory(),
        ]);
    }
    public function multisiteInventory(): WP_REST_Response
    {
        return new WP_REST_Response([
            'sites' => $this->container->get(MultisiteService::class)->inventory(),
            'license_usage' => $this->container->get(MultisiteService::class)->siteLicenseUsage(),
        ]);
    }
    public function saveTemplate(WP_REST_Request $request): WP_REST_Response
    {
        try {
            return new WP_REST_Response(
                $this->container->get(MultisiteService::class)->saveTemplate($request->get_json_params() ?: []),
                201
            );
        } catch (\Throwable $e) {
            return $this->upgradeResponse($e, 'agency');
        }
    }
    public function applyTemplate(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $params = $request->get_json_params() ?: [];

            return new WP_REST_Response(
                $this->container->get(MultisiteService::class)->applyTemplate(
                    (string) ($params['template_id'] ?? ''),
                    isset($params['blog_id']) ? (int) $params['blog_id'] : null
                )
            );
        } catch (\Throwable $e) {
            return $this->upgradeResponse($e, 'agency');
        }
    }
    public function saveWhiteLabel(WP_REST_Request $request): WP_REST_Response
    {
        try {
            return new WP_REST_Response(
                $this->container->get(MultisiteService::class)->saveWhiteLabel($request->get_json_params() ?: [])
            );
        } catch (\Throwable $e) {
            return $this->upgradeResponse($e, 'agency');
        }
    }
    public function cloud(): WP_REST_Response
    {
        return new WP_REST_Response($this->container->get(CloudClient::class)->status());
    }
    public function saveCloud(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $this->container->get(CloudClient::class)->saveSettings($request->get_json_params() ?: []);

            return new WP_REST_Response($this->container->get(CloudClient::class)->status());
        } catch (\Throwable $e) {
            return $this->upgradeResponse($e, 'agency');
        }
    }
    public function cloudBackup(): WP_REST_Response
    {
        $policies = $this->container->get(PolicyRepository::class)->all();

        return new WP_REST_Response($this->container->get(CloudClient::class)->backupPolicies($policies));
    }
}
