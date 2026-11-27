<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Diagnostics;

use WPAccessPolicyManager\Auth\PasskeyService;
use WPAccessPolicyManager\Licensing\Edition;
use WPAccessPolicyManager\Licensing\LicenseService;
use WPAccessPolicyManager\Policy\PolicyAnalyzer;
use WPAccessPolicyManager\Recovery\RecoveryService;
use WPAccessPolicyManager\Support\StagingHostDetector;

final class DiagnosticsService
{
    public function __construct(
        private readonly PolicyAnalyzer $analyzer,
        private readonly RecoveryService $recovery,
        private readonly PasskeyService $passkeys,
        private readonly ?LicenseService $license = null,
        private readonly ?StagingHostDetector $staging = null,
        private readonly ?CriticalAlertService $criticalAlerts = null,
    ) {
    }

    public function run(): array
    {
        global $wp_version;
        $license = $this->license ?? new LicenseService();
        $edition = $license->edition();
        $rp = $this->passkeys->relyingParty();
        // Redact nothing sensitive from RP; secrets live elsewhere.
        $idp = get_option('wpapm_idp', []);
        $idpSummary = [];
        if (is_array($idp)) {
            foreach ($idp as $id => $cfg) {
                $idpSummary[$id] = [
                    'configured' => is_array($cfg) && $cfg !== [],
                    'has_secret' => is_array($cfg) && ! empty($cfg['client_secret']),
                ];
            }
        }

        return [
            'wordpress_version' => $wp_version,
            'php_version' => PHP_VERSION,
            'https' => is_ssl(),
            'webauthn_available' => $this->passkeys->isAvailable(),
            'webauthn_ceremony' => 'wired',
            'rp' => $rp,
            'object_cache' => wp_using_ext_object_cache(),
            'recovery' => $this->recovery->readiness(),
            'policy_analysis' => $this->analyzer->analyze(),
            'plugin_version' => WPAPM_VERSION,
            'edition' => $edition->value,
            'feature_matrix' => $this->featureMatrix($edition),
            'staging_recommendations' => ($this->staging ?? new StagingHostDetector())->recommendations(),
            'critical_alerts' => $this->criticalAlerts(),
            'diagnostic_items' => $this->diagnosticItems(),
            'idp' => $idpSummary,
            'scim' => [
                'enabled' => (bool) get_option('wpapm_scim_enabled', false),
                'token_present' => (bool) get_option('wpapm_scim_token_hash', ''),
            ],
            'ldap_extension' => extension_loaded('ldap'),
            'licensing_note' => __('Paid features need the ncdLabs Site Access Policies Premium companion from ncdLabs.', 'ncdlabs-site-access-policies'),
            'upgrade_url' => \WPAccessPolicyManager\Support\AddonRegistry::instance()->upgradeUrl($edition->value === 'free' ? 'pro' : $edition->value),
        ];
    }

    /**
     * Fail-severity items for the Security Dashboard recommendations (warnings are excluded).
     *
     * @return list<array<string, mixed>>
     */
    public function criticalAlerts(): array
    {
        if ($this->criticalAlerts !== null) {
            return $this->criticalAlerts->list();
        }

        return [];
    }

    /**
     * Warning and critical findings with remediation metadata for the Diagnostics UI.
     *
     * @return list<array<string, mixed>>
     */
    public function diagnosticItems(): array
    {
        if ($this->criticalAlerts !== null) {
            return $this->criticalAlerts->listDiagnosticItems();
        }

        return [];
    }

    /** @return array<string, bool> */
    private function featureMatrix(Edition $edition): array
    {
        unset($edition);
        $addons = \WPAccessPolicyManager\Support\AddonRegistry::instance();

        return [
            'policies' => true,
            'passwords' => true,
            'passkeys' => $addons->has('passkeys'),
            'sessions_audit_recovery' => true,
            'access_groups' => $addons->has('access_groups'),
            'email_domains' => $addons->has('email_domains'),
            'appearance_profiles' => $addons->has('appearance_profiles'),
            'advanced_notifications' => $addons->has('advanced_notifications'),
            'full_import_export' => $addons->has('full_import_export'),
            'policy_templates' => $addons->has('policy_templates'),
            'white_label' => $addons->has('white_label'),
            'cloud_client' => $addons->has('cloud_client'),
            'identity_providers' => $addons->has('identity_providers'),
            'scim' => $addons->has('scim'),
            'siem' => $addons->has('siem'),
            'compliance' => $addons->has('compliance'),
        ];
    }
}
