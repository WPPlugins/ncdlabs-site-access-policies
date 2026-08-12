<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Diagnostics;

use WPAccessPolicyManager\Licensing\LicenseService;
use WPAccessPolicyManager\Policy\PolicyListSource;
use WPAccessPolicyManager\Support\AddonRegistry;

/**
 * Composes the Security Dashboard payload for GET /dashboard.
 *
 * Session/audit/alert/recovery/passkey providers are injected as callables so
 * unit tests do not need to double final WordPress-bound services.
 */
final class DashboardService
{
    /** Stable widget ids reserved for future reorder/hide preferences (`wpapm-dashboard-widgets`). */
    public const WIDGET_IDS = [
        'status_hero',
        'health_cards',
        'recommendations',
        'checklist',
        'activity',
        'security_tip',
    ];

    private const TIPS = [
        'dashboard.tip.passkeys',
        'dashboard.tip.observe',
        'dashboard.tip.simulator',
        'dashboard.tip.recovery',
        'dashboard.tip.https',
    ];

    /**
     * @param \Closure(): list<array<string, mixed>> $listActiveSessions
     * @param \Closure(int): list<array<string, mixed>> $searchAudit
     * @param \Closure(): list<array<string, mixed>> $listAlerts
     * @param \Closure(): bool $passkeyAvailable
     * @param \Closure(): int $passkeyCount
     * @param \Closure(): array{recovery_codes?: int, break_glass_configured?: bool, break_glass_enabled?: bool, ready?: bool} $recoveryReadiness
     * @param \Closure(): int $passwordCount
     * @param \Closure(): bool|null $httpsResolver
     */
    public function __construct(
        private readonly PolicyListSource $policies,
        private readonly LicenseService $license,
        private readonly \Closure $listActiveSessions,
        private readonly \Closure $searchAudit,
        private readonly \Closure $listAlerts,
        private readonly \Closure $passkeyAvailable,
        private readonly \Closure $passkeyCount,
        private readonly \Closure $recoveryReadiness,
        private readonly \Closure $passwordCount,
        private readonly ?\Closure $httpsResolver = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $all = $this->policies->all();
        $enabled = array_values(array_filter($all, static fn ($p) => ($p['status'] ?? '') === 'enabled'));
        $observeOnly = array_values(array_filter($all, static fn ($p) => ($p['status'] ?? '') === 'observe-only'));
        $activeSessions = count(($this->listActiveSessions)());
        $recentAudit = ($this->searchAudit)(10);
        $license = $this->license->status();
        $criticalAlerts = ($this->listAlerts)();
        $onboarding = (bool) get_option('wpapm_onboarding', false);
        $welcomeSeen = (bool) get_option('wpapm_welcome_seen', false);
        $globalObserve = (bool) get_option('wpapm_global_observe', false);
        $setupPolicyId = (int) get_option('wpapm_setup_policy_id', 0);
        $setupMode = (string) get_option('wpapm_setup_mode', '');
        $https = $this->https();
        $webauthn = (bool) ($this->passkeyAvailable)();
        $recovery = ($this->recoveryReadiness)();
        $passwordCount = (int) ($this->passwordCount)();
        $passkeyCount = (int) ($this->passkeyCount)();

        $checklist = $this->buildChecklist(
            $https,
            $enabled,
            $all,
            $recovery,
            $activeSessions,
            $webauthn,
        );
        $posture = $this->buildPosture($checklist);
        $maturity = $this->resolveMaturity(
            $onboarding,
            $welcomeSeen,
            $setupPolicyId,
            $criticalAlerts,
            $globalObserve,
            $enabled,
            $observeOnly,
        );
        $protection = $this->protectionStatus($maturity);
        $recommendations = $this->buildRecommendations($criticalAlerts, $onboarding, $enabled);
        $primaryAction = $this->primaryAction($maturity, $recommendations);
        $heroPepper = $this->heroPepper($maturity);
        $healthCards = $this->healthCards(
            $enabled,
            $all,
            $criticalAlerts,
            $passwordCount,
            $passkeyCount,
            $webauthn,
            $activeSessions,
            $https,
            $recovery,
            $globalObserve,
        );
        $activity = $this->mapActivity($recentAudit);
        $upgrade = $this->upgradeRecommendation($setupMode, $license);

        return [
            'active_policies' => count($enabled),
            'total_policies' => count($all),
            'active_sessions' => $activeSessions,
            'recent_audit' => $recentAudit,
            'license' => $license,
            'onboarding' => $onboarding,
            'welcome_seen' => $welcomeSeen,
            'critical_alerts' => $criticalAlerts,
            'maturity' => $maturity,
            'protection_status' => $protection,
            'posture' => $posture,
            'primary_action' => $primaryAction,
            'primary_recommendation' => $this->primaryRecommendationCopy($maturity, $recommendations, $protection),
            'hero_pepper' => $heroPepper,
            'health_cards' => $healthCards,
            'recommendations' => $recommendations,
            'checklist' => $checklist,
            'activity' => $activity,
            'tip' => $this->buildTip($recovery),
            'upgrade' => $upgrade,
            'widget_ids' => self::WIDGET_IDS,
            'widget_prefs_key' => 'wpapm-dashboard-widgets',
        ];
    }

    /**
     * @param list<array<string, mixed>> $enabled
     * @param list<array<string, mixed>> $all
     * @param array{recovery_codes?: int, break_glass_configured?: bool, break_glass_enabled?: bool, ready?: bool} $recovery
     * @return list<array{id: string, label: string, status: string, tone: string, detail: string, action?: array{label: string, href: string}}>
     */
    public function buildChecklist(
        bool $https,
        array $enabled,
        array $all,
        array $recovery,
        int $activeSessions,
        bool $webauthn,
    ): array {
        $hasEnabled = $enabled !== [];
        $hasPolicies = $all !== [];
        $authOk = $this->hasAuthenticationConfigured($enabled !== [] ? $enabled : $all);
        $recoveryReady = ! empty($recovery['ready']);
        $sessionsOk = $https || $activeSessions === 0;
        $howToFix = __('How to fix', 'ncdlabs-site-access-policies');

        return [
            [
                'id' => 'https',
                'label' => __('HTTPS', 'ncdlabs-site-access-policies'),
                'status' => $https ? 'ok' : 'missing',
                'tone' => $https ? 'ok' : 'warn',
                'detail' => $https
                    ? __('Site is served over HTTPS.', 'ncdlabs-site-access-policies')
                    : __('Passkeys and secure cookies need HTTPS in production.', 'ncdlabs-site-access-policies'),
                ...(
                    $https
                        ? []
                        : [
                            'action' => [
                                'label' => $howToFix,
                                'href' => '/alerts/https_missing',
                            ],
                        ]
                ),
            ],
            [
                'id' => 'active_policy',
                'label' => __('Active Policy', 'ncdlabs-site-access-policies'),
                'status' => $hasEnabled ? 'ok' : 'missing',
                'tone' => $hasEnabled ? 'ok' : 'warn',
                'detail' => $hasEnabled
                    ? sprintf(
                        /* translators: %d: number of enabled policies */
                        _n('%d enabled policy.', '%d enabled policies.', count($enabled), 'ncdlabs-site-access-policies'),
                        count($enabled)
                    )
                    : __('Enable at least one policy to enforce access rules.', 'ncdlabs-site-access-policies'),
                ...(
                    $hasEnabled
                        ? []
                        : [
                            'action' => [
                                'label' => $hasPolicies
                                    ? __('View policies', 'ncdlabs-site-access-policies')
                                    : __('Create policy', 'ncdlabs-site-access-policies'),
                                'href' => $hasPolicies ? '/policies' : '/policies/new',
                            ],
                        ]
                ),
            ],
            [
                'id' => 'authentication',
                'label' => __('Authentication', 'ncdlabs-site-access-policies'),
                'status' => $authOk ? 'ok' : 'missing',
                'tone' => $authOk ? 'ok' : 'warn',
                'detail' => $authOk
                    ? __('Active policies declare an authentication method.', 'ncdlabs-site-access-policies')
                    : __('Add password or WordPress login to your policies. Passkeys are available in Pro.', 'ncdlabs-site-access-policies'),
                ...(
                    $authOk
                        ? []
                        : [
                            'action' => [
                                'label' => $hasPolicies
                                    ? __('Edit policies', 'ncdlabs-site-access-policies')
                                    : __('Create policy', 'ncdlabs-site-access-policies'),
                                'href' => $hasPolicies ? '/policies' : '/policies/new',
                            ],
                        ]
                ),
            ],
            [
                'id' => 'recovery',
                'label' => __('Recovery', 'ncdlabs-site-access-policies'),
                'status' => $recoveryReady ? 'ok' : 'missing',
                'tone' => $recoveryReady ? 'ok' : 'warn',
                'detail' => $recoveryReady
                    ? __('Recovery codes or break-glass access is configured.', 'ncdlabs-site-access-policies')
                    : __('Add recovery codes or break-glass before passkey-only policies.', 'ncdlabs-site-access-policies'),
                ...(
                    $recoveryReady
                        ? []
                        : [
                            'action' => [
                                'label' => __('Set up recovery', 'ncdlabs-site-access-policies'),
                                'href' => '/settings#recovery',
                            ],
                        ]
                ),
            ],
            [
                'id' => 'secure_sessions',
                'label' => __('Secure Sessions', 'ncdlabs-site-access-policies'),
                'status' => $sessionsOk ? 'ok' : 'missing',
                'tone' => $sessionsOk ? 'ok' : 'warn',
                'detail' => $https
                    ? __('Sessions can use secure cookies over HTTPS.', 'ncdlabs-site-access-policies')
                    : (
                        $activeSessions > 0
                            ? __('Active sessions without HTTPS are not fully secure.', 'ncdlabs-site-access-policies')
                            : __('No active sessions; enable HTTPS before going live.', 'ncdlabs-site-access-policies')
                    ),
                ...(
                    $sessionsOk
                        ? []
                        : [
                            'action' => [
                                'label' => $howToFix,
                                'href' => '/alerts/https_missing',
                            ],
                        ]
                ),
            ],
            [
                'id' => 'passkey_readiness',
                'label' => __('Passkey Readiness', 'ncdlabs-site-access-policies'),
                'status' => $webauthn ? 'ok' : 'missing',
                'tone' => $webauthn ? 'ok' : 'warn',
                'detail' => $webauthn
                    ? __('WebAuthn is available in this environment.', 'ncdlabs-site-access-policies')
                    : __('Passkeys need HTTPS (or a local environment).', 'ncdlabs-site-access-policies'),
                ...(
                    $webauthn
                        ? []
                        : [
                            'action' => [
                                'label' => $howToFix,
                                'href' => '/alerts/webauthn_unavailable',
                            ],
                        ]
                ),
            ],
        ];
    }

    /**
     * @param list<array{status: string}> $checklist
     * @return array{label: string, score: int, checks_passed: int, checks_total: int}
     */
    public function buildPosture(array $checklist): array
    {
        $total = count($checklist);
        $passed = count(array_filter($checklist, static fn (array $item): bool => ($item['status'] ?? '') === 'ok'));
        $score = $total > 0 ? (int) round(($passed / $total) * 100) : 0;
        $label = match (true) {
            $score >= 90 => __('Excellent', 'ncdlabs-site-access-policies'),
            $score >= 70 => __('Good', 'ncdlabs-site-access-policies'),
            $score >= 40 => __('Needs Attention', 'ncdlabs-site-access-policies'),
            default => __('At Risk', 'ncdlabs-site-access-policies'),
        };

        return [
            'label' => $label,
            'score' => $score,
            'checks_passed' => $passed,
            'checks_total' => $total,
        ];
    }

    /**
     * @param list<array<string, mixed>> $criticalAlerts
     * @param list<array<string, mixed>> $enabled
     * @param list<array<string, mixed>> $observeOnly
     */
    public function resolveMaturity(
        bool $onboarding,
        bool $welcomeSeen,
        int $setupPolicyId,
        array $criticalAlerts,
        bool $globalObserve,
        array $enabled,
        array $observeOnly,
    ): string {
        if ($onboarding) {
            if (! $welcomeSeen && $setupPolicyId <= 0) {
                return 'new_install';
            }

            return 'setup_in_progress';
        }

        if ($criticalAlerts !== []) {
            return 'critical';
        }

        if ($globalObserve || ($enabled === [] && $observeOnly !== [])) {
            return 'observe_mode';
        }

        if ($enabled === []) {
            return 'needs_attention';
        }

        return 'healthy';
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public function mapActivity(array $rows): array
    {
        return array_values(array_map(function (array $row): array {
            $type = (string) ($row['event_type'] ?? '');

            return [
                'id' => (int) ($row['id'] ?? 0),
                'event_type' => $type,
                'label' => $this->activityLabel($type),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'result' => $row['result'] ?? null,
                'user_login' => $row['user_login'] ?? null,
                'user_id' => $row['user_id'] ?? null,
            ];
        }, $rows));
    }

    public function activityLabel(string $eventType): string
    {
        return match ($eventType) {
            'policy_created' => __('Policy created', 'ncdlabs-site-access-policies'),
            'policy_modified' => __('Policy updated', 'ncdlabs-site-access-policies'),
            'policy_deleted' => __('Policy deleted', 'ncdlabs-site-access-policies'),
            'policy_reordered' => __('Policies reordered', 'ncdlabs-site-access-policies'),
            'policy_matched' => __('Policy matched a request', 'ncdlabs-site-access-policies'),
            'successful_authentication' => __('Successful authentication', 'ncdlabs-site-access-policies'),
            'failed_authentication' => __('Failed authentication', 'ncdlabs-site-access-policies'),
            'partial_authentication' => __('Partial authentication', 'ncdlabs-site-access-policies'),
            'failed_authorization' => __('Authorization failed', 'ncdlabs-site-access-policies'),
            'session_revoked' => __('Session revoked', 'ncdlabs-site-access-policies'),
            'password_created' => __('Password added to vault', 'ncdlabs-site-access-policies'),
            'password_revoked' => __('Password revoked', 'ncdlabs-site-access-policies'),
            'password_rotated' => __('Password rotated', 'ncdlabs-site-access-policies'),
            'password_assigned' => __('Password assigned to policy', 'ncdlabs-site-access-policies'),
            'passkey_enrolled' => __('Passkey enrolled', 'ncdlabs-site-access-policies'),
            'passkey_revoked' => __('Passkey revoked', 'ncdlabs-site-access-policies'),
            'passkey_label_updated' => __('Passkey label updated', 'ncdlabs-site-access-policies'),
            'user_authorized' => __('User authorized', 'ncdlabs-site-access-policies'),
            'user_revoked' => __('User access revoked', 'ncdlabs-site-access-policies'),
            'settings_changed' => __('Settings updated', 'ncdlabs-site-access-policies'),
            'recovery_used' => __('Recovery access used', 'ncdlabs-site-access-policies'),
            'break_glass_status' => __('Break-glass status changed', 'ncdlabs-site-access-policies'),
            'critical_alert_fixed' => __('Security recommendation resolved', 'ncdlabs-site-access-policies'),
            'setup_applied', 'setup_completed' => __('Setup completed', 'ncdlabs-site-access-policies'),
            default => $eventType !== ''
                ? ucwords(str_replace('_', ' ', $eventType))
                : __('Activity', 'ncdlabs-site-access-policies'),
        };
    }

    private function https(): bool
    {
        if ($this->httpsResolver !== null) {
            return (bool) ($this->httpsResolver)();
        }

        return is_ssl();
    }

    /**
     * @param list<array<string, mixed>> $policies
     */
    private function hasAuthenticationConfigured(array $policies): bool
    {
        foreach ($policies as $policy) {
            $methods = $policy['auth_methods'] ?? [];
            if (is_array($methods) && $methods !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{label: string, tone: string, code: string}
     */
    private function protectionStatus(string $maturity): array
    {
        return match ($maturity) {
            'new_install', 'setup_in_progress' => [
                'label' => __('Setup Incomplete', 'ncdlabs-site-access-policies'),
                'tone' => 'info',
                'code' => 'setup_incomplete',
            ],
            'critical' => [
                'label' => __('Critical Issue', 'ncdlabs-site-access-policies'),
                'tone' => 'fail',
                'code' => 'critical',
            ],
            'needs_attention' => [
                'label' => __('Needs Attention', 'ncdlabs-site-access-policies'),
                'tone' => 'warn',
                'code' => 'needs_attention',
            ],
            'observe_mode' => [
                'label' => __('Observe Mode', 'ncdlabs-site-access-policies'),
                'tone' => 'info',
                'code' => 'observe_mode',
            ],
            default => [
                'label' => __('Protected', 'ncdlabs-site-access-policies'),
                'tone' => 'ok',
                'code' => 'protected',
            ],
        };
    }

    /**
     * @param list<array<string, mixed>> $criticalAlerts
     * @param list<array<string, mixed>> $enabled
     * @return list<array<string, mixed>>
     */
    private function buildRecommendations(array $criticalAlerts, bool $onboarding, array $enabled): array
    {
        $items = array_slice($criticalAlerts, 0, 3);
        if ($items !== []) {
            return array_values(array_map(static function (array $alert): array {
                return array_merge($alert, [
                    'kind' => 'critical_alert',
                    'why' => $alert['summary'] ?? ($alert['message'] ?? ''),
                    'href' => '/alerts/' . rawurlencode((string) ($alert['id'] ?? '')),
                ]);
            }, $items));
        }

        if ($onboarding) {
            return [[
                'id' => 'setup_incomplete',
                'code' => 'setup_incomplete',
                'kind' => 'setup',
                'title' => __('Finish Site Setup', 'ncdlabs-site-access-policies'),
                'summary' => __('Complete the setup assistant to finish configuring enforcement.', 'ncdlabs-site-access-policies'),
                'message' => __('Complete the setup assistant to finish configuring enforcement.', 'ncdlabs-site-access-policies'),
                'why' => __('Without a finished setup, access rules may not cover the paths you expect.', 'ncdlabs-site-access-policies'),
                'severity' => 'info',
                'autofix_available' => false,
                'docs_url' => null,
                'href' => '/setup',
            ]];
        }

        if ($enabled === []) {
            return [[
                'id' => 'no_active_policy',
                'code' => 'no_active_policy',
                'kind' => 'setup',
                'title' => __('Enable an Access Policy', 'ncdlabs-site-access-policies'),
                'summary' => __('No enabled policies are enforcing access right now.', 'ncdlabs-site-access-policies'),
                'message' => __('No enabled policies are enforcing access right now.', 'ncdlabs-site-access-policies'),
                'why' => __('Visitors may reach restricted paths until at least one policy is enabled.', 'ncdlabs-site-access-policies'),
                'severity' => 'warning',
                'autofix_available' => false,
                'docs_url' => null,
                'href' => '/policies',
            ]];
        }

        return [];
    }

    /**
     * @param list<array<string, mixed>> $recommendations
     * @return array{label: string, href: string}
     */
    private function primaryAction(string $maturity, array $recommendations): array
    {
        return match ($maturity) {
            'new_install', 'setup_in_progress' => [
                'label' => __('Continue Setup', 'ncdlabs-site-access-policies'),
                'href' => '/setup',
            ],
            'critical', 'needs_attention' => [
                'label' => isset($recommendations[0]['href'])
                    ? __('Review recommendation', 'ncdlabs-site-access-policies')
                    : __('Open diagnostics', 'ncdlabs-site-access-policies'),
                'href' => (string) ($recommendations[0]['href'] ?? '/diagnostics'),
            ],
            'observe_mode' => [
                'label' => __('Review policies', 'ncdlabs-site-access-policies'),
                'href' => '/policies',
            ],
            default => [
                'label' => __('Create Policy', 'ncdlabs-site-access-policies'),
                'href' => '/policies/new',
            ],
        };
    }

    /**
     * @return array{pose: string, message_key: string}
     */
    private function heroPepper(string $maturity): array
    {
        return match ($maturity) {
            'new_install' => ['pose' => 'wizard', 'message_key' => 'dashboard.hero.new_install'],
            'setup_in_progress' => ['pose' => 'checklist', 'message_key' => 'dashboard.hero.setup'],
            'critical' => ['pose' => 'concerned', 'message_key' => 'dashboard.hero.critical'],
            'needs_attention' => ['pose' => 'pointing', 'message_key' => 'dashboard.hero.attention'],
            'observe_mode' => ['pose' => 'inspect', 'message_key' => 'dashboard.hero.observe'],
            default => ['pose' => 'protected', 'message_key' => 'dashboard.hero.healthy'],
        };
    }

    /**
     * @param list<array<string, mixed>> $recommendations
     * @param array{label: string, tone: string, code: string} $protection
     */
    private function primaryRecommendationCopy(string $maturity, array $recommendations, array $protection): string
    {
        if ($recommendations !== []) {
            return (string) ($recommendations[0]['summary'] ?? $recommendations[0]['title'] ?? '');
        }

        return match ($maturity) {
            'healthy' => __('Your site looks protected. Keep reviewing activity and run the simulator when you change rules.', 'ncdlabs-site-access-policies'),
            'observe_mode' => __('Observe Mode is recording how policies would apply without blocking visitors.', 'ncdlabs-site-access-policies'),
            default => (string) ($protection['label'] ?? ''),
        };
    }

    /**
     * @param list<array<string, mixed>> $enabled
     * @param list<array<string, mixed>> $all
     * @param list<array<string, mixed>> $criticalAlerts
     * @param array{ready?: bool} $recovery
     * @return list<array<string, mixed>>
     */
    private function healthCards(
        array $enabled,
        array $all,
        array $criticalAlerts,
        int $passwordCount,
        int $passkeyCount,
        bool $webauthn,
        int $activeSessions,
        bool $https,
        array $recovery,
        bool $globalObserve,
    ): array {
        unset($webauthn);
        $protectionTone = $criticalAlerts !== [] ? 'fail' : ($enabled !== [] ? 'ok' : 'warn');
        $identityTone = ($passwordCount > 0 || $passkeyCount > 0 || $this->hasAuthenticationConfigured($enabled !== [] ? $enabled : $all))
            ? 'ok'
            : 'warn';
        $sessionsTone = $https ? 'ok' : ($activeSessions > 0 ? 'warn' : 'info');
        $siteTone = (! empty($recovery['ready']) && $https) ? 'ok' : 'warn';

        return [
            [
                'id' => 'protection',
                'title' => __('Protection', 'ncdlabs-site-access-policies'),
                'tone' => $protectionTone,
                'status' => $criticalAlerts !== []
                    ? __('Issues found', 'ncdlabs-site-access-policies')
                    : ($enabled !== [] ? __('Enforcing', 'ncdlabs-site-access-policies') : __('Not enforcing', 'ncdlabs-site-access-policies')),
                'detail' => $globalObserve
                    ? __('Global Observe Mode is on.', 'ncdlabs-site-access-policies')
                    : sprintf(
                        /* translators: 1: enabled policies, 2: total policies */
                        __('%1$d of %2$d policies enabled.', 'ncdlabs-site-access-policies'),
                        count($enabled),
                        count($all)
                    ),
                'action' => [
                    'label' => __('View policies', 'ncdlabs-site-access-policies'),
                    'href' => '/policies',
                ],
            ],
            [
                'id' => 'identity',
                'title' => __('Identity', 'ncdlabs-site-access-policies'),
                'tone' => $identityTone,
                'status' => $identityTone === 'ok'
                    ? __('Configured', 'ncdlabs-site-access-policies')
                    : __('Needs credentials', 'ncdlabs-site-access-policies'),
                'detail' => sprintf(
                    /* translators: 1: password count, 2: passkey count */
                    __('%1$d passwords · %2$d passkeys.', 'ncdlabs-site-access-policies'),
                    $passwordCount,
                    $passkeyCount
                ),
                'action' => [
                    'label' => __('Manage identity', 'ncdlabs-site-access-policies'),
                    'href' => '/passwords',
                ],
            ],
            [
                'id' => 'sessions',
                'title' => __('Sessions', 'ncdlabs-site-access-policies'),
                'tone' => $sessionsTone,
                'status' => sprintf(
                    /* translators: %d: active session count */
                    _n('%d active', '%d active', $activeSessions, 'ncdlabs-site-access-policies'),
                    $activeSessions
                ),
                'detail' => $https
                    ? __('Sessions use secure transport.', 'ncdlabs-site-access-policies')
                    : __('Enable HTTPS for secure session cookies.', 'ncdlabs-site-access-policies'),
                'action' => [
                    'label' => __('View sessions', 'ncdlabs-site-access-policies'),
                    'href' => '/sessions',
                ],
            ],
            [
                'id' => 'site_health',
                'title' => __('Site Health', 'ncdlabs-site-access-policies'),
                'tone' => $siteTone,
                'status' => $siteTone === 'ok'
                    ? __('Healthy', 'ncdlabs-site-access-policies')
                    : __('Review recommended', 'ncdlabs-site-access-policies'),
                'detail' => sprintf(
                    /* translators: 1: HTTPS yes/no, 2: recovery yes/no */
                    __('HTTPS %1$s · Recovery %2$s.', 'ncdlabs-site-access-policies'),
                    $https ? __('on', 'ncdlabs-site-access-policies') : __('off', 'ncdlabs-site-access-policies'),
                    ! empty($recovery['ready']) ? __('ready', 'ncdlabs-site-access-policies') : __('missing', 'ncdlabs-site-access-policies')
                ),
                'action' => [
                    'label' => ! empty($recovery['ready'])
                        ? __('Open diagnostics', 'ncdlabs-site-access-policies')
                        : __('Set up recovery', 'ncdlabs-site-access-policies'),
                    'href' => ! empty($recovery['ready']) ? '/diagnostics' : '/settings#recovery',
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $license
     * @return array{title: string, body: string, href: string, message_key: string}|null
     */
    private function upgradeRecommendation(string $setupMode, array $license): ?array
    {
        $addons = AddonRegistry::instance();
        if ($setupMode === 'idp' && ! $addons->has('identity_providers')) {
            return [
                'title' => __('Connect an Identity Provider', 'ncdlabs-site-access-policies'),
                'body' => __('OIDC and SAML sign-in need the Premium companion (Enterprise).', 'ncdlabs-site-access-policies'),
                'href' => (string) ($license['upgrade_url'] ?? $addons->upgradeUrl('enterprise')),
                'message_key' => 'upgrade.feature',
            ];
        }

        return null;
    }

    /**
     * @param array{ready?: bool} $recovery
     * @return array{message_key: string, action?: array{label: string, href: string}}
     */
    private function buildTip(array $recovery): array
    {
        $messageKey = self::TIPS[(int) gmdate('z') % count(self::TIPS)];
        $tip = ['message_key' => $messageKey];

        if ($messageKey === 'dashboard.tip.recovery' && empty($recovery['ready'])) {
            $tip['action'] = [
                'label' => __('Set up recovery', 'ncdlabs-site-access-policies'),
                'href' => '/settings#recovery',
            ];
        }

        return $tip;
    }
}
