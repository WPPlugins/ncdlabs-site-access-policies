<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$mode = get_option('wpapm_uninstall_mode', 'preserve');

if ($mode !== 'complete') {
    // Preserve data: only remove runtime hooks are already gone on uninstall.
    return;
}

require_once __DIR__ . '/ncdlabs-site-access-policies.php';

if (class_exists(\WPAccessPolicyManager\Database\Migrator::class)) {
    (new \WPAccessPolicyManager\Database\Migrator())->dropAll();
}

delete_option('wpapm_uninstall_mode');
delete_option('wpapm_policy_ui');
delete_option('wpapm_onboarding');
delete_option('wpapm_welcome_seen');
delete_option('wpapm_language_pack_locale');
delete_option('wpapm_setup_mode');
delete_option('wpapm_setup_policy_id');
delete_option('wpapm_notifications');
delete_option('wpapm_settings');
delete_option('wpapm_global_observe');
delete_option('wpapm_audit_retention_days');
delete_option('wpapm_anonymize_ip');
delete_option('wpapm_pepper_guidance');
delete_option('wpapm_ncdlabs_admin_menu');
delete_option('wpapm_review_prompt');
delete_option('wpapm_last_backup');
delete_option('wpapm_idp');
delete_option('wpapm_scim_enabled');
delete_option('wpapm_siem_endpoints');
delete_option('wpapm_license');
delete_option('wpapm_db_version');
delete_option('wpapm_version');
