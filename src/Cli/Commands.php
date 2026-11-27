<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}
/**
 * WP-CLI commands for developer automation (Free+).
 *
 * @package WPAccessPolicyManager
 */

if (! defined('WP_CLI') || ! WP_CLI) {
    return;
}

WP_CLI::add_command('wpapm policy list', static function (): void {
    $policies = \WPAccessPolicyManager\wpapm_container()
        ->get(\WPAccessPolicyManager\Policy\PolicyRepository::class)
        ->all();
    WP_CLI::print_value($policies, ['format' => 'json']);
});

WP_CLI::add_command('wpapm policy get', static function ($args): void {
    $id = (int) ($args[0] ?? 0);
    $policy = \WPAccessPolicyManager\wpapm_container()
        ->get(\WPAccessPolicyManager\Policy\PolicyRepository::class)
        ->find($id);
    if (! $policy) {
        WP_CLI::error(__('Policy not found', 'ncdlabs-site-access-policies'));
    }
    WP_CLI::print_value($policy, ['format' => 'json']);
});

WP_CLI::add_command('wpapm analyze', static function (): void {
    $result = \WPAccessPolicyManager\wpapm_container()
        ->get(\WPAccessPolicyManager\Policy\PolicyAnalyzer::class)
        ->analyze();
    WP_CLI::print_value($result, ['format' => 'json']);
});

WP_CLI::add_command('wpapm simulate', static function ($args, $assoc): void {
    $result = \WPAccessPolicyManager\wpapm_container()
        ->get(\WPAccessPolicyManager\Policy\PolicySimulator::class)
        ->simulate([
            'hostname' => (string) ($assoc['host'] ?? wp_parse_url(home_url(), PHP_URL_HOST)),
            'path' => (string) ($assoc['path'] ?? '/'),
            'authentication_method' => (string) ($assoc['method'] ?? ''),
        ]);
    WP_CLI::print_value($result, ['format' => 'json']);
});

WP_CLI::add_command('wpapm export', static function (): void {
    $payload = \WPAccessPolicyManager\wpapm_container()
        ->get(\WPAccessPolicyManager\ImportExport\ImportExportService::class)
        ->export(['policies', 'settings', 'access_groups', 'email_domains']);
    WP_CLI::print_value($payload, ['format' => 'json']);
});

WP_CLI::add_command('wpapm session list', static function (): void {
    $sessions = \WPAccessPolicyManager\wpapm_container()
        ->get(\WPAccessPolicyManager\Session\SessionService::class)
        ->listActive();
    WP_CLI::print_value($sessions, ['format' => 'json']);
});

WP_CLI::add_command('wpapm session revoke', static function ($args): void {
    $id = (int) ($args[0] ?? 0);
    \WPAccessPolicyManager\wpapm_container()
        ->get(\WPAccessPolicyManager\Session\SessionService::class)
        ->revoke($id);
    /* translators: %d: session ID. */
    WP_CLI::success(sprintf(__('Session %d revoked', 'ncdlabs-site-access-policies'), $id));
});

WP_CLI::add_command('wpapm license status', static function (): void {
    $status = \WPAccessPolicyManager\wpapm_container()
        ->get(\WPAccessPolicyManager\Licensing\LicenseService::class)
        ->status();
    WP_CLI::print_value($status, ['format' => 'json']);
});

WP_CLI::add_command('wpapm diagnostics', static function (): void {
    $result = \WPAccessPolicyManager\wpapm_container()
        ->get(\WPAccessPolicyManager\Diagnostics\DiagnosticsService::class)
        ->run();
    WP_CLI::print_value($result, ['format' => 'json']);
});
