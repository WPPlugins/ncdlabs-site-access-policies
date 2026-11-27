<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Diagnostics;

use WPAccessPolicyManager\Audit\AuditService;
use WPAccessPolicyManager\Auth\PasskeyService;
use WPAccessPolicyManager\Policy\PolicyAnalyzer;
use WPAccessPolicyManager\Recovery\RecoveryService;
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
        private readonly ?RecoveryService $recovery = null,
    ) {
    }

    /**
     * All diagnostic findings with remediation links (warnings and critical).
     *
     * @return list<array<string, mixed>>
     */
    public function listDiagnosticItems(): array
    {
        return array_values(array_map(
            fn (array $item) => $this->presentDiagnosticSummary($item),
            $this->collectDiagnosticItems(),
        ));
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
        foreach ($this->collectDiagnosticItems() as $alert) {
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
        foreach ($this->collectDiagnosticItems() as $candidate) {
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
     * @return list<array<string, mixed>>
     */
    private function collectDiagnosticItems(): array
    {
        $items = [];
        $analysis = $this->analyzer->analyze();

        foreach ($analysis['errors'] ?? [] as $index => $error) {
            if (! is_array($error)) {
                continue;
            }
            $items[] = $this->buildDiagnosticItem(
                (string) ($error['code'] ?? 'policy_error'),
                isset($error['policy_id']) ? (int) $error['policy_id'] : null,
                (string) ($error['message'] ?? __('Policy configuration error.', 'ncdlabs-site-access-policies')),
                'critical',
                'policy_' . ($error['code'] ?? 'policy_error') . '_' . ($error['policy_id'] ?? 0) . '_' . $index,
            );
        }

        foreach ($analysis['warnings'] ?? [] as $index => $warning) {
            if (! is_array($warning)) {
                continue;
            }
            $code = (string) ($warning['code'] ?? 'policy_warning');
            $policyId = isset($warning['policy_id']) ? (int) $warning['policy_id'] : null;
            $items[] = $this->buildDiagnosticItem(
                $code,
                $policyId,
                (string) ($warning['message'] ?? __('Policy configuration warning.', 'ncdlabs-site-access-policies')),
                'warning',
                'policy_' . $code . '_' . ($policyId ?? 0) . '_' . $index,
                $policyId ? 'Policy #' . $policyId : $code,
            );
        }

        $missingHttps = ! is_ssl() && wp_get_environment_type() !== 'local';
        if ($missingHttps) {
            $message = __('This site is not being served over HTTPS.', 'ncdlabs-site-access-policies');
            $items[] = $this->buildDiagnosticItem('https_missing', null, $message, 'critical', 'https_missing');
        } elseif (! $this->passkeys->isAvailable()) {
            $message = __('WebAuthn / passkeys are not available in this environment.', 'ncdlabs-site-access-policies');
            $items[] = $this->buildDiagnosticItem('webauthn_unavailable', null, $message, 'critical', 'webauthn_unavailable');
        }

        if ($this->recovery !== null && empty($this->recovery->readiness()['ready'])) {
            $message = __('Add recovery codes or break-glass before passkey-only policies.', 'ncdlabs-site-access-policies');
            $items[] = $this->buildDiagnosticItem('recovery_missing', null, $message, 'warning', 'recovery_missing');
        }

        $scimEnabled = (bool) get_option('wpapm_scim_enabled', false);
        $scimTokenPresent = (bool) get_option('wpapm_scim_token_hash', '');
        if ($scimEnabled && ! $scimTokenPresent) {
            $message = __('SCIM is enabled but no token hash is stored.', 'ncdlabs-site-access-policies');
            $items[] = $this->buildDiagnosticItem('scim_token_missing', null, $message, 'warning', 'scim_token_missing');
        }

        $tips = ($this->staging ?? new StagingHostDetector())->recommendations();
        foreach ($tips as $tip) {
            if (! is_array($tip)) {
                continue;
            }
            $tipId = (string) ($tip['id'] ?? 'staging');
            if ($tipId === 'ok') {
                continue;
            }
            $severity = (string) ($tip['severity'] ?? '');
            if (in_array($severity, ['success', 'ok', 'info'], true)) {
                continue;
            }
            if ($tipId === 'https' && $missingHttps) {
                continue;
            }
            $message = (string) ($tip['message'] ?? __('Staging environment requires attention.', 'ncdlabs-site-access-policies'));
            $mappedSeverity = in_array($severity, ['error', 'danger', 'fail'], true) ? 'critical' : 'warning';
            $code = $tipId === 'https' ? 'https_missing' : $tipId;
            $items[] = $this->buildDiagnosticItem(
                $code,
                null,
                $message,
                $mappedSeverity,
                'staging_' . $tipId,
                $tipId,
            );
        }

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDiagnosticItem(
        string $code,
        ?int $policyId,
        string $message,
        string $severity,
        string $id,
        ?string $meta = null,
    ): array {
        $metaBlock = $this->catalog($code, $policyId, $message);

        return array_merge($metaBlock, [
            'id' => $id,
            'code' => $code,
            'message' => $message,
            'policy_id' => $policyId,
            'severity' => $severity,
            'meta' => $meta ?? ($policyId ? 'Policy #' . $policyId : $code),
        ]);
    }

    /**
     * @return array{title:string,summary:string,explanation:list<string>,impact:string,steps:list<string>,autofix:?array<string,mixed>,edit_path:?string}
     */
    private function catalog(string $code, ?int $policyId, string $message): array
    {
        $editPath = $policyId ? '/policies/' . $policyId : null;

        return match ($code) {
            'invalid_redirect' => [
                'title' => __('Invalid Redirect', 'ncdlabs-site-access-policies'),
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
                'title' => __('Broken Authorization Tree', 'ncdlabs-site-access-policies'),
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
                'title' => __('Invalid Policy Scope', 'ncdlabs-site-access-policies'),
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
                'title' => __('HTTPS Required', 'ncdlabs-site-access-policies'),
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
                'title' => __('Passkeys Unavailable', 'ncdlabs-site-access-policies'),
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
                'title' => __('Staging Site Is Indexable', 'ncdlabs-site-access-policies'),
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
            'missing_password' => [
                'title' => __('Vault Password Not Assigned', 'ncdlabs-site-access-policies'),
                'summary' => __('Password authentication is enabled but no vault credential is linked.', 'ncdlabs-site-access-policies'),
                'explanation' => [
                    $message,
                    __('Visitors challenged with password auth need a vault credential assigned to this policy.', 'ncdlabs-site-access-policies'),
                ],
                'impact' => __('Password challenges on this policy will fail until a vault password is assigned.', 'ncdlabs-site-access-policies'),
                'steps' => [
                    __('Open the policy and assign a password from the Passwords vault.', 'ncdlabs-site-access-policies'),
                    __('Or remove password authentication if it is not needed yet.', 'ncdlabs-site-access-policies'),
                ],
                'autofix' => null,
                'edit_path' => $editPath,
                'docs_url' => null,
                'docs_label' => null,
            ],
            'duplicate_scope' => [
                'title' => __('Duplicate Policy Scope', 'ncdlabs-site-access-policies'),
                'summary' => __('Another policy already uses the same Where scope.', 'ncdlabs-site-access-policies'),
                'explanation' => [
                    $message,
                    __('Only the first matching policy wins. Duplicate scopes make it harder to predict which rules apply.', 'ncdlabs-site-access-policies'),
                ],
                'impact' => __('This policy may never match, or enforcement may appear inconsistent.', 'ncdlabs-site-access-policies'),
                'steps' => [
                    __('Review both policies and adjust their Where settings so scopes do not overlap.', 'ncdlabs-site-access-policies'),
                    __('Reorder policies if one should take precedence over the other.', 'ncdlabs-site-access-policies'),
                ],
                'autofix' => null,
                'edit_path' => $editPath,
                'docs_url' => null,
                'docs_label' => null,
            ],
            'missing_authentication' => [
                'title' => __('No Authentication Methods', 'ncdlabs-site-access-policies'),
                'summary' => __('This enabled policy does not require any sign-in methods.', 'ncdlabs-site-access-policies'),
                'explanation' => [
                    $message,
                    __('Enabled policies that allow access should declare how visitors authenticate, or explicitly deny by default.', 'ncdlabs-site-access-policies'),
                ],
                'impact' => __('Protected content may stay open to everyone, or challenges may never appear.', 'ncdlabs-site-access-policies'),
                'steps' => [
                    __('Open the policy and add at least one authentication method.', 'ncdlabs-site-access-policies'),
                    __('Or set the default action to deny if the policy should block access outright.', 'ncdlabs-site-access-policies'),
                ],
                'autofix' => null,
                'edit_path' => $editPath,
                'docs_url' => null,
                'docs_label' => null,
            ],
            'missing_login_url' => [
                'title' => __('Login URL Not Confirmed', 'ncdlabs-site-access-policies'),
                'summary' => __('WordPress login is enabled but the login page path is not confirmed.', 'ncdlabs-site-access-policies'),
                'explanation' => [
                    $message,
                    __('Without a confirmed login URL, visitors can be redirected in a loop between the challenge and wp-login.', 'ncdlabs-site-access-policies'),
                ],
                'impact' => __('Sign-in flows that rely on WordPress login may fail or loop.', 'ncdlabs-site-access-policies'),
                'steps' => [
                    __('Open the policy wizard and confirm the WordPress login address.', 'ncdlabs-site-access-policies'),
                    __('Use the detected login path from wp-login.php unless you intentionally hide login elsewhere.', 'ncdlabs-site-access-policies'),
                ],
                'autofix' => null,
                'edit_path' => $editPath,
                'docs_url' => null,
                'docs_label' => null,
            ],
            'shadowed' => [
                'title' => __('Policy May Be Shadowed', 'ncdlabs-site-access-policies'),
                'summary' => __('An earlier entire-site policy may match before this one.', 'ncdlabs-site-access-policies'),
                'explanation' => [
                    $message,
                    __('Policies are evaluated in list order. An earlier entire-site policy can prevent this policy from ever matching.', 'ncdlabs-site-access-policies'),
                ],
                'impact' => __('This policy’s rules may never run for some or all requests.', 'ncdlabs-site-access-policies'),
                'steps' => [
                    __('Review policy order on the Policies screen.', 'ncdlabs-site-access-policies'),
                    __('Narrow the earlier policy’s scope or move this policy above it if it should take precedence.', 'ncdlabs-site-access-policies'),
                ],
                'autofix' => null,
                'edit_path' => $editPath,
                'docs_url' => null,
                'docs_label' => null,
            ],
            'recovery_missing' => [
                'title' => __('Recovery Not Configured', 'ncdlabs-site-access-policies'),
                'summary' => __('No recovery codes or break-glass token are ready yet.', 'ncdlabs-site-access-policies'),
                'explanation' => [
                    $message,
                    __('Passkey-only and other strict policies need a recovery path so administrators can regain access.', 'ncdlabs-site-access-policies'),
                ],
                'impact' => __('You may be locked out if passkeys are lost and no recovery path exists.', 'ncdlabs-site-access-policies'),
                'steps' => [
                    __('Open Settings and scroll to Recovery.', 'ncdlabs-site-access-policies'),
                    __('Generate one-time recovery codes and store them offline, or create a break-glass token for emergencies.', 'ncdlabs-site-access-policies'),
                ],
                'autofix' => null,
                'edit_path' => '/settings',
                'docs_url' => null,
                'docs_label' => null,
            ],
            'scim_token_missing' => [
                'title' => __('SCIM Token Missing', 'ncdlabs-site-access-policies'),
                'summary' => __('SCIM provisioning is enabled but no bearer token is stored.', 'ncdlabs-site-access-policies'),
                'explanation' => [
                    $message,
                    __('Identity providers need a SCIM token to authenticate provisioning requests to this site.', 'ncdlabs-site-access-policies'),
                ],
                'impact' => __('User and group sync from your IdP will fail until a token is configured.', 'ncdlabs-site-access-policies'),
                'steps' => [
                    __('Open Enterprise settings and generate or paste a SCIM bearer token.', 'ncdlabs-site-access-policies'),
                    __('Configure the same token in your identity provider’s SCIM integration.', 'ncdlabs-site-access-policies'),
                ],
                'autofix' => null,
                'edit_path' => '/enterprise',
                'docs_url' => null,
                'docs_label' => null,
            ],
            default => [
                'title' => __('Configuration Alert', 'ncdlabs-site-access-policies'),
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
    private function presentDiagnosticSummary(array $alert): array
    {
        $autofixAvailable = is_array($alert['autofix'] ?? null) && ! empty($alert['autofix']['available']);

        return [
            'id' => $alert['id'],
            'code' => $alert['code'],
            'title' => $alert['title'],
            'message' => $alert['message'],
            'severity' => $alert['severity'],
            'policy_id' => $alert['policy_id'],
            'meta' => $alert['meta'] ?? null,
            'autofix_available' => $autofixAvailable,
            'docs_url' => $alert['docs_url'] ?? null,
            'href' => '/alerts/' . $alert['id'],
            'remediate_label' => $autofixAvailable
                ? __('Review & fix', 'ncdlabs-site-access-policies')
                : __('How to fix', 'ncdlabs-site-access-policies'),
        ];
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
        if ((string) get_option('blog_public', '1') !== '0') {
            add_option('wpapm_previous_blog_public', (string) get_option('blog_public', '1'), '', false);
        }
        update_option('blog_public', '0');

        return [
            'ok' => true,
            'message' => __('Search engine indexing is now discouraged for this site.', 'ncdlabs-site-access-policies'),
        ];
    }
}
