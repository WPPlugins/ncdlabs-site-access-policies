<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

require_once __DIR__ . '/ncdlabs-site-access-policies.php';

$wpapm_uninstall_site = static function (): void {
    // Restore visibility only when this plugin changed it and an administrator
    // has not since changed the value.
    $previous = get_option('wpapm_previous_blog_public', null);
    if ($previous !== null) {
        if ((string) get_option('blog_public', '1') === '0') {
            update_option('blog_public', (string) $previous);
        }
        delete_option('wpapm_previous_blog_public');
    }

    if (get_option('wpapm_uninstall_mode', 'preserve') !== 'complete') {
        return;
    }

    if (class_exists(\WPAccessPolicyManager\Database\Migrator::class)) {
        (new \WPAccessPolicyManager\Database\Migrator())->dropAll();
    }

    foreach ([
        'wpapm_uninstall_mode', 'wpapm_policy_ui', 'wpapm_onboarding',
        'wpapm_welcome_seen', 'wpapm_language_pack_locale', 'wpapm_setup_mode',
        'wpapm_setup_policy_id', 'wpapm_notifications', 'wpapm_settings',
        'wpapm_global_observe', 'wpapm_audit_retention_days', 'wpapm_anonymize_ip',
        'wpapm_pepper_guidance', 'wpapm_ncdlabs_admin_menu', 'wpapm_review_prompt',
        'wpapm_last_backup', 'wpapm_idp', 'wpapm_scim_enabled', 'wpapm_siem_endpoints',
        'wpapm_license', 'wpapm_db_version', 'wpapm_version',
        'wpapm_evaluation_traces', 'wpapm_live_trace_enabled', 'wpapm_live_trace_until',
        'wpapm_simulator_scenarios', 'wpapm_previous_blog_public',
    ] as $option) {
        delete_option($option);
    }
};

if (is_multisite()) {
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $wpapm_site_id) {
        switch_to_blog((int) $wpapm_site_id);
        try {
            $wpapm_uninstall_site();
        } finally {
            restore_current_blog();
        }
    }
} else {
    $wpapm_uninstall_site();
}
