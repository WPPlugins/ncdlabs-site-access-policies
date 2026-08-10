<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Diagnostics;

use WPAccessPolicyManager\Audit\AuditService;
use WPAccessPolicyManager\Auth\PasskeyService;
use WPAccessPolicyManager\Policy\PolicyAnalyzer;
use WPAccessPolicyManager\Support\StagingHostDetector;

/**
 * Security Dashboard recommendations with explanation copy and safe auto-fixes.
 */
final class CriticalAlertService
{
    public function __construct(
        private readonly PolicyAnalyzer $analyzer,
        private readonly PasskeyService $passkeys,
        private readonly PolicyMutationPort $policies,
        private readonly ?StagingHostDetector $staging = null,
        private readonly ?AuditService $audit = null,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        return array_values(array_map(
            fn (array $alert) => $this->presentSummary($alert),
            $this->collect(),
        ));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(string $id): ?array
    {
        foreach ($this->collect() as $alert) {
            if (($alert['id'] ?? '') === $id) {
                return $this->presentDetail($alert);
            }
        }

        return null;
    }

    /**
     * @return array{ok:bool,message:string,alert:?array<string, mixed>}
     */
    public function fix(string $id): array
    {
        $alert = null;
        foreach ($this->collect() as $candidate) {
            if (($candidate['id'] ?? '') === $id) {
                $alert = $candidate;
                break;
            }
        }

        if ($alert === null) {
            return [
                'ok' => false,
                'message' => __('Alert not found or already resolved.', 'ncdlabs-site-access-policies'),
                'alert' => null,
            ];
        }

        $autofix = $alert['autofix'] ?? null;
        if (! is_array($autofix) || empty($autofix['available']) || empty($autofix['id'])) {
            return [
                'ok' => false,
                'message' => __('No automatic fix is available for this alert.', 'ncdlabs-site-access-policies'),
                'alert' => $this->presentDetail($alert),
            ];
        }

        $fixId = (string) $autofix['id'];
        $result = match ($fixId) {
            'clear_redirect' => $this->fixClearRedirect($alert),
            'disable_policy' => $this->fixDisablePolicy($alert),
            'discourage_indexing' => $this->fixDiscourageIndexing(),
            default => [
                'ok' => false,
                'message' => __('Unknown automatic fix.', 'ncdlabs-site-access-policies'),
            ],
        };

        if (! empty($result['ok'])) {
            $this->audit?->log('critical_alert_fixed', [
                'result' => 'ok',
                'alert_id' => $id,
                'fix_id' => $fixId,
                'policy_id' => $alert['policy_id'] ?? null,
                'code' => $alert['code'] ?? null,
            ]);
        }

        $remaining = $this->get($id);

        return [
            'ok' => (bool) ($result['ok'] ?? false),
            'message' => (string) ($result['message'] ?? ''),
            'alert' => $remaining,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collect(): array
    {
        $alerts = [];
        $analysis = $this->analyzer->analyze();

        foreach ($analysis['errors'] ?? [] as $index => $error) {
            if (! is_array($error)) {
                continue;
            }
            $policyId = isset($error['policy_id']) ? (int) $error['policy_id'] : null;
            $code = (string) ($error['code'] ?? 'policy_error');
            $message = (string) ($error['message'] ?? __('Policy configuration error.', 'ncdlabs-site-access-policies'));
            $meta = $this->catalog($code, $policyId, $message);
            $alerts[] = array_merge($meta, [
                'id' => 'policy_' . $code . '_' . ($policyId ?? 0) . '_' . $index,
                'code' => $code,
                'message' => $message,
                'policy_id' => $policyId,
                'severity' => 'critical',
            ]);
        }

        $missingHttps = ! is_ssl() && wp_get_environment_type() !== 'local';
        if ($missingHttps) {
            $message = __('This site is not being served over HTTPS.', 'ncdlabs-site-access-policies');
            $meta = $this->catalog('https_missing', null, $message);
            $alerts[] = array_merge($meta, [
                'id' => 'https_missing',
                'code' => 'https_missing',
                'message' => $message,
                'policy_id' => null,
                'severity' => 'critical',
            ]);
        } elseif (! $this->passkeys->isAvailable()) {
            $message = __('WebAuthn / passkeys are not available in this environment.', 'ncdlabs-site-access-policies');
            $meta = $this->catalog('webauthn_unavailable', null, $message);
            $alerts[] = array_merge($meta, [
                'id' => 'webauthn_unavailable',
                'code' => 'webauthn_unavailable',
                'message' => $message,
                'policy_id' => null,
                'severity' => 'critical',
            ]);
        }

        $tips = ($this->staging ?? new StagingHostDetector())->recommendations();
        foreach ($tips as $tip) {
            if (! is_array($tip)) {
                continue;
            }
            $severity = (string) ($tip['severity'] ?? '');
            $tipId = (string) ($tip['id'] ?? 'staging');
            if ($tipId === 'ok' || ! in_array($severity, ['error', 'danger', 'fail'], true)) {
                continue;
            }
            $message = (string) ($tip['message'] ?? __('Staging environment requires attention.', 'ncdlabs-site-access-policies'));
            $meta = $this->catalog($tipId, null, $message);
            $alerts[] = array_merge($meta, [
                'id' => 'staging_' . $tipId,
                'code' => $tipId,
                'message' => $message,
                'policy_id' => null,
                'severity' => 'critical',
            ]);
        }

        return $alerts;
    }

    /**
     * @return array{title:string,summary:string,explanation:list<string>,impact:string,steps:list<string>,autofix:?array<string,mixed>,edit_path:?string}
     */
    private function catalog(string $code, ?int $policyId, string $message): array
    {
        $editPath = $policyId ? '/policies/' . $policyId : null;

        return match ($code) {
            'invalid_redirect' => [
                'title' => __('Invalid redirect', 'ncdlabs-site-access-policies'),
                'summary' => __('This policy’s post-auth redirect is unsafe or may loop.', 'ncdlabs-site-access-policies'),
                'explanation' => [
                    $message,
                    __('Redirects must stay on this site and must not point back at the same protected path, or visitors can get stuck in a loop after signing in.', 'ncdlabs-site-access-policies'),
                ],
                'impact' => __('Visitors who pass the challenge may fail to reach the content they requested.', 'ncdlabs-site-access-policies'),
                'steps' => [
                    __('Open the policy and clear or correct the redirect URL under behavior settings.', 'ncdlabs-site-access-policies'),
                    __('Prefer leaving redirect empty so the original request URL is restored.', 'ncdlabs-site-access-policies'),
                ],
                'autofix' => [
                    'available' => $policyId !== null,
                    'id' => 'clear_redirect',
                    'label' => __('Clear redirect', 'ncdlabs-site-access-policies'),
                    'description' => __('Removes the redirect so successful sign-in returns visitors to the URL they requested.', 'ncdlabs-site-access-policies'),
                    'destructive' => false,
                ],
                'edit_path' => $editPath,
                'docs_url' => null,
                'docs_label' => null,
            ],
            'invalid_authz_tree' => [
                'title' => __('Broken authorization tree', 'ncdlabs-site-access-policies'),
                'summary' => __('The Who/authorization rules on this policy are not valid.', 'ncdlabs-site-access-policies'),
                'explanation' => [
                    $message,
                    __('Authorization trees must use supported predicates and match the policy’s authentication methods. An invalid tree can deny everyone or behave unexpectedly.', 'ncdlabs-site-access-policies'),
                ],
                'impact' => __('Access decisions for this policy may fail closed or reject intended users.', 'ncdlabs-site-access-policies'),
                'steps' => [
                    __('Open the policy wizard and rebuild the Who rules (Simple or Advanced tree).', 'ncdlabs-site-access-policies'),
                    __('If you need a temporary workaround, disable the policy until the tree is fixed.', 'ncdlabs-site-access-policies'),
                ],
                'autofix' => [
                    'available' => $policyId !== null,
                    'id' => 'disable_policy',
                    'label' => __('Disable policy', 'ncdlabs-site-access-policies'),
                    'description' => __('Turns the policy off so it no longer matches requests. You can re-enable it after editing.', 'ncdlabs-site-access-policies'),
                    'destructive' => true,
                ],
                'edit_path' => $editPath,
                'docs_url' => null,
                'docs_label' => null,
            ],
            'invalid_scope' => [
                'title' => __('Invalid policy scope', 'ncdlabs-site-access-policies'),
                'summary' => __('Where this policy applies is not a valid scope value.', 'ncdlabs-site-access-policies'),
                'explanation' => [
                    $message,
                    __('Scope tells the decision engine which requests match. An invalid scope means the policy may never match—or may match incorrectly—until corrected.', 'ncdlabs-site-access-policies'),
                ],
                'impact' => __('Protected content may remain open, or the wrong requests may be challenged.', 'ncdlabs-site-access-policies'),
                'steps' => [
                    __('Edit the policy Where settings and choose a supported scope (path, domain name, or entire site).', 'ncdlabs-site-access-policies'),
                    __('Disable the policy if you need to stop evaluation immediately.', 'ncdlabs-site-access-policies'),
                ],
                'autofix' => [
                    'available' => $policyId !== null,
                    'id' => 'disable_policy',
                    'label' => __('Disable policy', 'ncdlabs-site-access-policies'),
                    'description' => __('Turns the policy off until you correct its scope.', 'ncdlabs-site-access-policies'),
                    'destructive' => true,
                ],
                'edit_path' => $editPath,
                'docs_url' => null,
                'docs_label' => null,
            ],
            'https_missing', 'https' => [
                'title' => __('HTTPS required', 'ncdlabs-site-access-policies'),
                'summary' => __('Obtain an SSL/TLS certificate before passkeys and secure sessions can work.', 'ncdlabs-site-access-policies'),
                'explanation' => [
                    $message,
                    __('WordPress cannot issue a certificate for you. Install one on the web server first (Let’s Encrypt is a free option), then serve this site over HTTPS.', 'ncdlabs-site-access-policies'),
                ],
                'impact' => __('Passkeys, secure cookies, and other HTTPS-only features will not work until visitors reach the site over TLS.', 'ncdlabs-site-access-policies'),
                'steps' => [
                    __('Point your domain’s DNS A/AAAA records at this server (or enable SSL in your host’s control panel if they manage certificates).', 'ncdlabs-site-access-policies'),
                    __('Install an ACME client such as Certbot, or use your host’s free Let’s Encrypt toggle.', 'ncdlabs-site-access-policies'),
                    __('Request and install a certificate for your domain from Let’s Encrypt.', 'ncdlabs-site-access-policies'),
                    __('Confirm the site loads at https://… then set WordPress Address and Site Address to the HTTPS URLs under Settings → General.', 'ncdlabs-site-access-policies'),
                ],
                'autofix' => null,
                'edit_path' => null,
                'docs_url' => 'https://letsencrypt.org/getting-started/',
                'docs_label' => __('Let’s Encrypt guide', 'ncdlabs-site-access-policies'),
            ],
            'webauthn_unavailable' => [
                'title' => __('Passkeys unavailable', 'ncdlabs-site-access-policies'),
                'summary' => __('This environment cannot run WebAuthn / passkey ceremonies.', 'ncdlabs-site-access-policies'),
                'explanation' => [
                    $message,
                    __('Passkeys need a WebAuthn-capable setup. If the site is already on HTTPS and this still appears, check hosting restrictions or browser support.', 'ncdlabs-site-access-policies'),
                ],
                'impact' => __('Passkey authentication and registration will fail until WebAuthn is available.', 'ncdlabs-site-access-policies'),
                'steps' => [
                    __('Confirm the site is served over HTTPS in production.', 'ncdlabs-site-access-policies'),
                    __('For local development only, set WP_ENVIRONMENT_TYPE to local.', 'ncdlabs-site-access-policies'),
                    __('Until then, avoid enabling passkey-only policies.', 'ncdlabs-site-access-policies'),
                ],
                'autofix' => null,
                'edit_path' => null,
                'docs_url' => 'https://letsencrypt.org/getting-started/',
                'docs_label' => __('Let’s Encrypt guide', 'ncdlabs-site-access-policies'),
            ],
            'blog_public' => [
                'title' => __('Staging site is indexable', 'ncdlabs-site-access-policies'),
                'summary' => __('Search engines are still allowed to index this non-production host.', 'ncdlabs-site-access-policies'),
                'explanation' => [
                    $message,
                    __('Staging and preview hosts should discourage search engines so drafts and test content are not published into search results.', 'ncdlabs-site-access-policies'),
                ],
                'impact' => __('Staging URLs or content may appear in public search results.', 'ncdlabs-site-access-policies'),
                'steps' => [
                    __('In WordPress Settings → Reading, enable “Discourage search engines from indexing this site”.', 'ncdlabs-site-access-policies'),
                    __('Or use the automatic fix below to set that option now.', 'ncdlabs-site-access-policies'),
                ],
                'autofix' => [
                    'available' => true,
                    'id' => 'discourage_indexing',
                    'label' => __('Discourage indexing', 'ncdlabs-site-access-policies'),
                    'description' => __('Sets WordPress “Search engine visibility” to discourage indexing (blog_public = 0).', 'ncdlabs-site-access-policies'),
                    'destructive' => false,
                ],
                'edit_path' => null,
                'docs_url' => null,
                'docs_label' => null,
            ],
            default => [
                'title' => __('Configuration alert', 'ncdlabs-site-access-policies'),
                'summary' => $message,
                'explanation' => [
                    $message,
                    __('Review Diagnostics and the related policy settings to resolve this issue.', 'ncdlabs-site-access-policies'),
                ],
                'impact' => __('Access enforcement may behave unexpectedly until this is resolved.', 'ncdlabs-site-access-policies'),
                'steps' => [
                    __('Open Diagnostics for the full health snapshot.', 'ncdlabs-site-access-policies'),
                    $policyId
                        ? __('Edit the related policy and correct the highlighted setting.', 'ncdlabs-site-access-policies')
                        : __('Follow the remediation steps for this environment.', 'ncdlabs-site-access-policies'),
                ],
                'autofix' => $policyId !== null ? [
                    'available' => true,
                    'id' => 'disable_policy',
                    'label' => __('Disable policy', 'ncdlabs-site-access-policies'),
                    'description' => __('Turns the related policy off as a temporary workaround.', 'ncdlabs-site-access-policies'),
                    'destructive' => true,
                ] : null,
                'edit_path' => $editPath,
                'docs_url' => null,
                'docs_label' => null,
            ],
        };
    }

    /**
     * @param array<string, mixed> $alert
     * @return array<string, mixed>
     */
    private function presentSummary(array $alert): array
    {
        return [
            'id' => $alert['id'],
            'code' => $alert['code'],
            'title' => $alert['title'],
            'summary' => $alert['summary'],
            'message' => $alert['message'],
            'severity' => $alert['severity'],
            'policy_id' => $alert['policy_id'],
            'autofix_available' => is_array($alert['autofix'] ?? null) && ! empty($alert['autofix']['available']),
            'docs_url' => $alert['docs_url'] ?? null,
        ];
    }

    /**
     * @param array<string, mixed> $alert
     * @return array<string, mixed>
     */
    private function presentDetail(array $alert): array
    {
        return [
            'id' => $alert['id'],
            'code' => $alert['code'],
            'title' => $alert['title'],
            'summary' => $alert['summary'],
            'message' => $alert['message'],
            'severity' => $alert['severity'],
            'policy_id' => $alert['policy_id'],
            'explanation' => $alert['explanation'],
            'impact' => $alert['impact'],
            'steps' => $alert['steps'],
            'autofix' => $alert['autofix'],
            'edit_path' => $alert['edit_path'],
            'docs_url' => $alert['docs_url'] ?? null,
            'docs_label' => $alert['docs_label'] ?? null,
            'resolved' => false,
        ];
    }

    /**
     * @param array<string, mixed> $alert
     * @return array{ok:bool,message:string}
     */
    private function fixClearRedirect(array $alert): array
    {
        $policyId = (int) ($alert['policy_id'] ?? 0);
        $policy = $this->policies->find($policyId);
        if (! $policy) {
            return ['ok' => false, 'message' => __('Policy not found.', 'ncdlabs-site-access-policies')];
        }

        $behavior = is_array($policy['behavior'] ?? null) ? $policy['behavior'] : [];
        $behavior['redirect'] = '';
        $updated = $this->policies->update($policyId, [
            'behavior' => $behavior,
            'change_notes' => 'Auto-fix: clear invalid redirect',
        ]);

        if (! $updated) {
            return ['ok' => false, 'message' => __('Could not update the policy.', 'ncdlabs-site-access-policies')];
        }

        return [
            'ok' => true,
            'message' => __('Redirect cleared. Visitors will return to the requested URL after sign-in.', 'ncdlabs-site-access-policies'),
        ];
    }

    /**
     * @param array<string, mixed> $alert
     * @return array{ok:bool,message:string}
     */
    private function fixDisablePolicy(array $alert): array
    {
        $policyId = (int) ($alert['policy_id'] ?? 0);
        $policy = $this->policies->find($policyId);
        if (! $policy) {
            return ['ok' => false, 'message' => __('Policy not found.', 'ncdlabs-site-access-policies')];
        }
        if (! empty($policy['is_default'])) {
            return ['ok' => false, 'message' => __('The default policy cannot be disabled from this fix.', 'ncdlabs-site-access-policies')];
        }

        $updated = $this->policies->update($policyId, [
            'status' => 'disabled',
            'change_notes' => 'Auto-fix: disable policy with critical configuration error',
        ]);

        if (! $updated) {
            return ['ok' => false, 'message' => __('Could not disable the policy.', 'ncdlabs-site-access-policies')];
        }

        return [
            'ok' => true,
            'message' => __('Policy disabled. It will no longer match requests until you re-enable it.', 'ncdlabs-site-access-policies'),
        ];
    }

    /**
     * @return array{ok:bool,message:string}
     */
    private function fixDiscourageIndexing(): array
    {
        update_option('blog_public', '0');

        return [
            'ok' => true,
            'message' => __('Search engine indexing is now discouraged for this site.', 'ncdlabs-site-access-policies'),
        ];
    }
}
