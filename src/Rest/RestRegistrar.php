<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Rest;

use WPAccessPolicyManager\Container;
use WPAccessPolicyManager\Rest\Controllers\AccessGroupsController;
use WPAccessPolicyManager\Rest\Controllers\AuditRecoveryController;
use WPAccessPolicyManager\Rest\Controllers\AuthChallengeController;
use WPAccessPolicyManager\Rest\Controllers\DashboardController;
use WPAccessPolicyManager\Rest\Controllers\DeactivationFeedbackController;
use WPAccessPolicyManager\Rest\Controllers\DiagnosticsController;
use WPAccessPolicyManager\Rest\Controllers\EnterpriseController;
use WPAccessPolicyManager\Rest\Controllers\PasskeysController;
use WPAccessPolicyManager\Rest\Controllers\PasswordsController;
use WPAccessPolicyManager\Rest\Controllers\PoliciesController;
use WPAccessPolicyManager\Rest\Controllers\ReviewPromptController;
use WPAccessPolicyManager\Rest\Controllers\SettingsController;
use WPAccessPolicyManager\Rest\Controllers\SetupController;
use WPAccessPolicyManager\Rest\Controllers\SimulatorController;
use WPAccessPolicyManager\Rest\Controllers\UsersSessionsController;
use WPAccessPolicyManager\Support\Capabilities;

final class RestRegistrar
{
    private const NS = 'wpapm/v1';

    public function __construct(private readonly Container $container)
    {
    }

    public function register(): void
    {
        $dashboard = $this->container->get(DashboardController::class);
        $policies = $this->container->get(PoliciesController::class);
        $simulator = $this->container->get(SimulatorController::class);
        $passwords = $this->container->get(PasswordsController::class);
        $passkeys = $this->container->get(PasskeysController::class);
        $usersSessions = $this->container->get(UsersSessionsController::class);
        $auditRecovery = $this->container->get(AuditRecoveryController::class);
        $diagnostics = $this->container->get(DiagnosticsController::class);
        $settings = $this->container->get(SettingsController::class);
        $setup = $this->container->get(SetupController::class);
        $accessGroups = $this->container->get(AccessGroupsController::class);
        $enterprise = $this->container->get(EnterpriseController::class);
        $auth = $this->container->get(AuthChallengeController::class);
        $deactivationFeedback = $this->container->get(DeactivationFeedbackController::class);
        $reviewPrompt = $this->container->get(ReviewPromptController::class);

        register_rest_route(self::NS, '/deactivate-feedback', [
            'methods' => 'POST',
            'callback' => [$deactivationFeedback, 'submit'],
            'permission_callback' => [$deactivationFeedback, 'permission'],
        ]);

        $this->route('/review-prompt', 'GET', [$reviewPrompt, 'get'], 'manage_wpag');
        $this->route('/review-prompt', 'POST', [$reviewPrompt, 'update'], 'manage_wpag');

        $this->route('/dashboard', 'GET', [$dashboard, 'dashboard'], 'manage_wpag');
        $this->route('/alerts/(?P<id>[a-zA-Z0-9_\\-]+)', 'GET', [$dashboard, 'getAlert'], 'manage_wpag');
        $this->route('/alerts/(?P<id>[a-zA-Z0-9_\\-]+)/fix', 'POST', [$dashboard, 'fixAlert'], 'manage_wpag');
        $this->route('/policies', 'GET', [$policies, 'listPolicies'], 'manage_wpag_policies');
        $this->route('/policies', 'POST', [$policies, 'createPolicy'], 'manage_wpag_policies');
        $this->route('/policies/(?P<id>\\d+)', 'GET', [$policies, 'getPolicy'], 'manage_wpag_policies');
        $this->route('/policies/(?P<id>\\d+)', 'PUT', [$policies, 'updatePolicy'], 'manage_wpag_policies');
        $this->route('/policies/(?P<id>\\d+)', 'DELETE', [$policies, 'deletePolicy'], 'manage_wpag_policies');
        $this->route('/policies/reorder', 'POST', [$policies, 'reorderPolicies'], 'manage_wpag_policies');
        $this->route('/policies/(?P<id>\\d+)/revisions', 'GET', [$policies, 'policyRevisions'], 'manage_wpag_policies');
        $this->route('/simulate', 'POST', [$policies, 'simulate'], 'manage_wpag_policies');
        $this->route('/simulator/scenarios', 'GET', [$simulator, 'listSimulatorScenarios'], 'manage_wpag_policies');
        $this->route('/simulator/scenarios', 'POST', [$simulator, 'saveSimulatorScenario'], 'manage_wpag_policies');
        $this->route('/simulator/scenarios/(?P<id>[a-zA-Z0-9_\\-]+)', 'DELETE', [$simulator, 'deleteSimulatorScenario'], 'manage_wpag_policies');
        $this->route('/simulator/scenarios/import', 'POST', [$simulator, 'importSimulatorScenarios'], 'manage_wpag_policies');
        $this->route('/simulator/scenarios/export', 'GET', [$simulator, 'exportSimulatorScenarios'], 'manage_wpag_policies');
        $this->route('/analyze', 'GET', [$policies, 'analyze'], 'manage_wpag_policies');
        $this->route('/scope/validate', 'POST', [$policies, 'validateScope'], 'manage_wpag_policies');
        $this->route('/passwords', 'GET', [$passwords, 'listPasswords'], 'manage_wpag_passwords');
        $this->route('/passwords', 'POST', [$passwords, 'createPassword'], 'manage_wpag_passwords');
        $this->route('/passwords/(?P<id>\\d+)/revoke', 'POST', [$passwords, 'revokePassword'], 'manage_wpag_passwords');
        $this->route('/passwords/(?P<id>\\d+)/rotate', 'POST', [$passwords, 'rotatePassword'], 'manage_wpag_passwords');
        $this->route('/passwords/(?P<id>\\d+)/expiration', 'POST', [$passwords, 'passwordExpiration'], 'manage_wpag_passwords');
        $this->route('/passwords/(?P<id>\\d+)/assign', 'POST', [$passwords, 'assignPassword'], 'manage_wpag_passwords');
        $this->route('/passkeys', 'GET', [$passkeys, 'listPasskeys'], 'manage_wpag_passkeys');
        $this->route('/passkeys/register/options', 'POST', [$passkeys, 'passkeyRegisterOptions'], 'manage_wpag_passkeys');
        $this->route('/passkeys/register', 'POST', [$passkeys, 'passkeyRegister'], 'manage_wpag_passkeys');
        $this->route('/passkeys/(?P<id>\\d+)/label', 'POST', [$passkeys, 'updatePasskeyLabel'], 'manage_wpag_passkeys');
        $this->route('/passkeys/(?P<id>\\d+)/revoke', 'POST', [$passkeys, 'revokePasskey'], 'manage_wpag_passkeys');
        $this->route('/users', 'GET', [$usersSessions, 'listUsers'], 'manage_wpag_users');
        $this->route('/users/authorize', 'POST', [$usersSessions, 'authorizeUsers'], 'manage_wpag_users');
        $this->route('/users/(?P<id>\\d+)/authorize', 'POST', [$usersSessions, 'authorizeUser'], 'manage_wpag_users');
        $this->route('/users/(?P<id>\\d+)/revoke', 'POST', [$usersSessions, 'revokeUser'], 'manage_wpag_users');
        $this->route('/site-users', 'GET', [$usersSessions, 'listSiteUsers'], 'manage_wpag');
        $this->route('/site-roles', 'GET', [$usersSessions, 'listSiteRoles'], 'manage_wpag');
        $this->route('/site-login-url', 'GET', [$usersSessions, 'siteLoginUrl'], 'manage_wpag');
        $this->route('/sessions', 'GET', [$usersSessions, 'listSessions'], 'manage_wpag_sessions');
        $this->route('/sessions/(?P<id>\\d+)/revoke', 'POST', [$usersSessions, 'revokeSession'], 'manage_wpag_sessions');
        $this->route('/audit', 'GET', [$auditRecovery, 'audit'], 'view_wpag_audit');
        $this->route('/audit/export', 'GET', [$auditRecovery, 'auditExport'], 'view_wpag_audit');
        $this->route('/recovery', 'GET', [$auditRecovery, 'listRecovery'], 'manage_wpag_settings');
        $this->route('/recovery/codes', 'POST', [$auditRecovery, 'recoveryCodes'], 'manage_wpag_settings');
        $this->route('/recovery/break-glass', 'POST', [$auditRecovery, 'breakGlass'], 'manage_wpag_settings');
        $this->route('/recovery/break-glass/(?P<id>\\d+)', 'POST', [$auditRecovery, 'setBreakGlassStatus'], 'manage_wpag_settings');
        $this->route('/diagnostics', 'GET', [$diagnostics, 'diagnostics'], 'manage_wpag_diagnostics');
        $this->route('/pepper/resolve', 'POST', [$diagnostics, 'resolvePepper'], 'manage_wpag');
        $this->route('/trace', 'GET', [$diagnostics, 'listTraces'], 'manage_wpag_diagnostics');
        $this->route('/trace/live', 'POST', [$diagnostics, 'setLiveTracing'], 'manage_wpag_diagnostics');
        $this->route('/trace/(?P<id>[a-zA-Z0-9_:\\-]+)', 'GET', [$diagnostics, 'getTrace'], 'manage_wpag_diagnostics');
        $this->route('/trace/(?P<id>[a-zA-Z0-9_:\\-]+)/export', 'GET', [$diagnostics, 'exportTrace'], 'manage_wpag_diagnostics');
        $this->route('/trace/(?P<id>[a-zA-Z0-9_:\\-]+)/explain', 'GET', [$diagnostics, 'explainTrace'], 'manage_wpag_diagnostics');
        $this->route('/staging/recommendations', 'GET', [$diagnostics, 'stagingRecommendations'], 'manage_wpag_diagnostics');
        $this->route('/license', 'GET', [$settings, 'license'], 'manage_wpag_settings');
        $this->route('/license', 'POST', [$settings, 'saveLicense'], 'manage_wpag_settings');
        $this->route('/settings', 'GET', [$settings, 'settings'], 'manage_wpag_settings');
        $this->route('/settings', 'POST', [$settings, 'saveSettings'], 'manage_wpag_settings');
        $this->route('/setup/modes', 'GET', [$setup, 'setupModes'], 'manage_wpag_settings');
        $this->route('/setup/preview', 'POST', [$setup, 'setupPreview'], 'manage_wpag_settings');
        $this->route('/setup/apply', 'POST', [$setup, 'setupApply'], 'manage_wpag_settings');
        $this->route('/setup/skip', 'POST', [$setup, 'setupSkip'], 'manage_wpag_settings');
        $this->route('/access-groups', 'GET', [$accessGroups, 'listGroups'], 'manage_wpag_access_groups');
        $this->route('/access-groups', 'POST', [$accessGroups, 'createGroup'], 'manage_wpag_access_groups');
        $this->route('/access-groups/(?P<id>\\d+)', 'PUT', [$accessGroups, 'updateGroup'], 'manage_wpag_access_groups');
        $this->route('/access-groups/(?P<id>\\d+)', 'DELETE', [$accessGroups, 'deleteGroup'], 'manage_wpag_access_groups');
        $this->route('/email-domains', 'GET', [$accessGroups, 'listDomains'], 'manage_wpag_access_groups');
        $this->route('/email-domains', 'POST', [$accessGroups, 'createDomain'], 'manage_wpag_access_groups');
        $this->route('/appearance', 'GET', [$settings, 'appearance'], 'manage_wpag_appearance');
        $this->route('/appearance', 'POST', [$settings, 'saveAppearance'], 'manage_wpag_appearance');
        $this->route('/notifications', 'GET', [$settings, 'notifications'], 'manage_wpag_notifications');
        $this->route('/notifications', 'POST', [$settings, 'saveNotifications'], 'manage_wpag_notifications');
        $this->route('/import-export/export', 'GET', [$settings, 'exportConfig'], 'manage_wpag_import_export');
        $this->route('/import-export/import', 'POST', [$settings, 'importConfig'], 'manage_wpag_import_export');
        $this->route('/multisite', 'GET', [$settings, 'multisite'], 'manage_wpag_settings');
        $this->route('/multisite/inventory', 'GET', [$settings, 'multisiteInventory'], 'manage_wpag_settings');
        $this->route('/multisite/templates', 'POST', [$settings, 'saveTemplate'], 'manage_wpag_settings');
        $this->route('/multisite/templates/apply', 'POST', [$settings, 'applyTemplate'], 'manage_wpag_settings');
        $this->route('/multisite/white-label', 'POST', [$settings, 'saveWhiteLabel'], 'manage_wpag_settings');
        $this->route('/enterprise/idp', 'GET', [$enterprise, 'idp'], 'manage_wpag_settings');
        $this->route('/enterprise/idp', 'POST', [$enterprise, 'saveIdp'], 'manage_wpag_settings');
        $this->route('/enterprise/compliance', 'GET', [$enterprise, 'compliance'], 'manage_wpag_settings');
        $this->route('/enterprise/scim', 'GET', [$enterprise, 'scim'], 'manage_wpag_settings');
        $this->route('/enterprise/scim/token', 'POST', [$enterprise, 'scimToken'], 'manage_wpag_settings');
        $this->route('/enterprise/siem', 'GET', [$enterprise, 'siem'], 'manage_wpag_settings');
        $this->route('/enterprise/siem', 'POST', [$enterprise, 'saveSiem'], 'manage_wpag_settings');
        $this->route('/cloud', 'GET', [$settings, 'cloud'], 'manage_wpag_settings');
        $this->route('/cloud', 'POST', [$settings, 'saveCloud'], 'manage_wpag_settings');
        $this->route('/cloud/backup', 'POST', [$settings, 'cloudBackup'], 'manage_wpag_settings');

        // Public auth endpoints (rate-limited).
        register_rest_route(self::NS, '/auth/password', [
            'methods' => 'POST',
            'callback' => [$auth, 'authPassword'],
            'permission_callback' => '__return_true',
        ]);
        register_rest_route(self::NS, '/auth/passkey/options', [
            'methods' => 'POST',
            'callback' => [$auth, 'authPasskeyOptions'],
            'permission_callback' => '__return_true',
        ]);
        register_rest_route(self::NS, '/auth/passkey', [
            'methods' => 'POST',
            'callback' => [$auth, 'authPasskey'],
            'permission_callback' => '__return_true',
        ]);
        register_rest_route(self::NS, '/auth/recovery', [
            'methods' => 'POST',
            'callback' => [$auth, 'authRecovery'],
            'permission_callback' => '__return_true',
        ]);
        register_rest_route(self::NS, '/auth/email/request', [
            'methods' => 'POST',
            'callback' => [$auth, 'authEmailRequest'],
            'permission_callback' => '__return_true',
        ]);
        register_rest_route(self::NS, '/auth/email/confirm', [
            'methods' => 'POST',
            'callback' => [$auth, 'authEmailConfirm'],
            'permission_callback' => '__return_true',
        ]);
        register_rest_route(self::NS, '/auth/idp/start', [
            'methods' => 'GET',
            'callback' => [$auth, 'authIdpStart'],
            'permission_callback' => '__return_true',
        ]);
        register_rest_route(self::NS, '/auth/idp/callback', [
            'methods' => 'GET,POST',
            'callback' => [$auth, 'authIdpCallback'],
            'permission_callback' => '__return_true',
        ]);
        register_rest_route(self::NS, '/scim/(?P<resource>[A-Za-z]+)', [
            'methods' => 'GET,POST,PUT,PATCH,DELETE',
            'callback' => [$enterprise, 'scimHandle'],
            'permission_callback' => [$enterprise, 'scimPermission'],
        ]);
        register_rest_route(self::NS, '/scim/(?P<resource>[A-Za-z]+)/(?P<id>[^/]+)', [
            'methods' => 'GET,PUT,PATCH,DELETE',
            'callback' => [$enterprise, 'scimHandle'],
            'permission_callback' => [$enterprise, 'scimPermission'],
        ]);
    }

    private function route(string $path, string $method, callable $callback, string $cap): void
    {
        register_rest_route(self::NS, $path, [
            'methods' => $method,
            'callback' => $callback,
            'permission_callback' => static fn () => Capabilities::currentUserCan($cap),
        ]);
    }
}
