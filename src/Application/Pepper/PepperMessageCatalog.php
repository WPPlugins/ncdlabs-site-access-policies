<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Pepper;
/**
 * Localized PePper message catalog. Keys are stable; bodies use __().
 *
 * @phpstan-type MessageDef array{title: string, body: string, cta?: string, severity: string, dismissible: bool}
 */
final class PepperMessageCatalog
{
    
    /**
     * @return array<string, MessageDef>
     */
    public function all(): array
    {
        return [
            'ui.dismiss' => [
                'title' => __('Dismiss', 'ncdlabs-site-access-policies'),
                'body' => '',
                'severity' => 'info',
                'dismissible' => false,
            ],
            'dashboard.onboarding' => [
                'title' => __('Protect This Site', 'ncdlabs-site-access-policies'),
                'body' => __('Run the setup assistant to create your first access policy.', 'ncdlabs-site-access-policies'),
                'cta' => __('Open setup', 'ncdlabs-site-access-policies'),
                'severity' => 'info',
                'dismissible' => true,
            ],
            'dashboard.empty_policies' => [
                'title' => __('No Custom Policies Yet', 'ncdlabs-site-access-policies'),
                'body' => __('Policies decide who can reach paths and hosts. Create one when you are ready.', 'ncdlabs-site-access-policies'),
                'cta' => __('Create a policy', 'ncdlabs-site-access-policies'),
                'severity' => 'info',
                'dismissible' => true,
            ],
            'dashboard.hero.new_install' => [
                'title' => __('Welcome', 'ncdlabs-site-access-policies'),
                'body' => __('Set up protection for this site. The setup assistant takes a few steps.', 'ncdlabs-site-access-policies'),
                'cta' => __('Open setup', 'ncdlabs-site-access-policies'),
                'severity' => 'info',
                'dismissible' => false,
            ],
            'dashboard.hero.setup' => [
                'title' => __('Setup in Progress', 'ncdlabs-site-access-policies'),
                'body' => __('Finish the remaining setup steps.', 'ncdlabs-site-access-policies'),
                'cta' => __('Continue setup', 'ncdlabs-site-access-policies'),
                'severity' => 'info',
                'dismissible' => false,
            ],
            'dashboard.hero.healthy' => [
                'title' => __('Site Protected', 'ncdlabs-site-access-policies'),
                'body' => __('Protection is active. Tips stay brief unless something needs attention.', 'ncdlabs-site-access-policies'),
                'severity' => 'success',
                'dismissible' => true,
            ],
            'dashboard.hero.critical' => [
                'title' => __('This Needs a Fix', 'ncdlabs-site-access-policies'),
                'body' => __('A critical configuration issue needs attention. Review the recommendation first.', 'ncdlabs-site-access-policies'),
                'cta' => __('Review', 'ncdlabs-site-access-policies'),
                'severity' => 'danger',
                'dismissible' => false,
            ],
            'dashboard.hero.attention' => [
                'title' => __('A Few Steps Left', 'ncdlabs-site-access-policies'),
                'body' => __('A few configuration steps remain.', 'ncdlabs-site-access-policies'),
                'cta' => __('Review', 'ncdlabs-site-access-policies'),
                'severity' => 'warning',
                'dismissible' => true,
            ],
            'dashboard.hero.observe' => [
                'title' => __('Observe Mode', 'ncdlabs-site-access-policies'),
                'body' => __('Policies are evaluated without blocking visitors — useful while you validate rules.', 'ncdlabs-site-access-policies'),
                'cta' => __('Review policies', 'ncdlabs-site-access-policies'),
                'severity' => 'info',
                'dismissible' => true,
            ],
            'dashboard.tip.passkeys' => [
                'title' => __('Passkeys Resist Phishing', 'ncdlabs-site-access-policies'),
                'body' => __('Pro passkeys bind credentials to your site origin, so look-alike domains cannot steal them.', 'ncdlabs-site-access-policies'),
                'severity' => 'info',
                'dismissible' => true,
            ],
            'dashboard.tip.observe' => [
                'title' => __('Validate Safely', 'ncdlabs-site-access-policies'),
                'body' => __('Observe Mode lets you see how policies would apply before you enforce them.', 'ncdlabs-site-access-policies'),
                'severity' => 'info',
                'dismissible' => true,
            ],
            'dashboard.tip.simulator' => [
                'title' => __('Test Before You Enforce', 'ncdlabs-site-access-policies'),
                'body' => __('The policy simulator uses the same decision pipeline as live traffic — without changing sessions.', 'ncdlabs-site-access-policies'),
                'severity' => 'info',
                'dismissible' => true,
            ],
            'dashboard.tip.recovery' => [
                'title' => __('Keep a Recovery Path', 'ncdlabs-site-access-policies'),
                'body' => __('Recovery codes or break-glass access prevent lockouts when passkeys or IdP sign-in fail.', 'ncdlabs-site-access-policies'),
                'severity' => 'info',
                'dismissible' => true,
            ],
            'dashboard.tip.https' => [
                'title' => __('HTTPS Unlocks Stronger Auth', 'ncdlabs-site-access-policies'),
                'body' => __('Secure cookies and WebAuthn passkeys require HTTPS outside local development.', 'ncdlabs-site-access-policies'),
                'severity' => 'info',
                'dismissible' => true,
            ],
            'dashboard.recommendations.empty' => [
                'title' => __('No Urgent Recommendations', 'ncdlabs-site-access-policies'),
                'body' => __('Critical checks look clear. Review the checklist when you change policies or hosting.', 'ncdlabs-site-access-policies'),
                'severity' => 'success',
                'dismissible' => true,
            ],
            'setup.welcome' => [
                'title' => __('Setup Assistant', 'ncdlabs-site-access-policies'),
                'body' => __('Pick a recipe, then refine where and who. Changes apply only when you confirm.', 'ncdlabs-site-access-policies'),
                'severity' => 'info',
                'dismissible' => false,
            ],
            'setup.success' => [
                'title' => __('Setup Complete', 'ncdlabs-site-access-policies'),
                'body' => __('Your protection policy is in place. Refine it anytime from Policies.', 'ncdlabs-site-access-policies'),
                'cta' => __('View policies', 'ncdlabs-site-access-policies'),
                'severity' => 'success',
                'dismissible' => true,
            ],
            'policy.wizard_complete' => [
                'title' => __('Policy Ready to Activate', 'ncdlabs-site-access-policies'),
                'body' => __('Review the summary, run the simulator if you like, then activate when ready.', 'ncdlabs-site-access-policies'),
                'severity' => 'info',
                'dismissible' => true,
            ],
            'policy.validation_error' => [
                'title' => __('This Policy Needs a Fix', 'ncdlabs-site-access-policies'),
                'body' => __('Check the highlighted fields. PePper points at configuration issues — not secrets.', 'ncdlabs-site-access-policies'),
                'severity' => 'warning',
                'dismissible' => true,
            ],
            'simulator.idle' => [
                'title' => __('Try a Request Safely', 'ncdlabs-site-access-policies'),
                'body' => __('Simulate a visitor without changing sessions or cookies. Results use the same decision pipeline as live traffic.', 'ncdlabs-site-access-policies'),
                'severity' => 'info',
                'dismissible' => true,
            ],
            'simulator.running' => [
                'title' => __('Evaluating…', 'ncdlabs-site-access-policies'),
                'body' => __('Uses the same rules as live traffic: conditions, authentication, authorization, and challenge.', 'ncdlabs-site-access-policies'),
                'severity' => 'info',
                'dismissible' => false,
            ],
            'simulator.allowed' => [
                'title' => __('Access Would Be Allowed', 'ncdlabs-site-access-policies'),
                'body' => __('This test request passed policy evaluation.', 'ncdlabs-site-access-policies'),
                'severity' => 'success',
                'dismissible' => true,
            ],
            'simulator.denied' => [
                'title' => __('Access Would Be Denied', 'ncdlabs-site-access-policies'),
                'body' => __('Review the timeline and explanation to see which rule blocked the request.', 'ncdlabs-site-access-policies'),
                'severity' => 'danger',
                'dismissible' => true,
            ],
            'simulator.challenge' => [
                'title' => __('A Challenge Would Appear', 'ncdlabs-site-access-policies'),
                'body' => __('The visitor would need to satisfy authentication before continuing.', 'ncdlabs-site-access-policies'),
                'severity' => 'warning',
                'dismissible' => true,
            ],
            'diagnostics.healthy' => [
                'title' => __('Looking Healthy', 'ncdlabs-site-access-policies'),
                'body' => __('Core checks passed. Expand technical details only if you need the full details.', 'ncdlabs-site-access-policies'),
                'severity' => 'success',
                'dismissible' => true,
            ],
            'diagnostics.issues' => [
                'title' => __('Something Needs Attention', 'ncdlabs-site-access-policies'),
                'body' => __('Review warnings below. Enable live tracing temporarily if you need an Evaluation Trace.', 'ncdlabs-site-access-policies'),
                'severity' => 'warning',
                'dismissible' => true,
            ],
            'diagnostics.explain' => [
                'title' => __('Here’s What Happened', 'ncdlabs-site-access-policies'),
                'body' => __('Built from the Evaluation Trace. Secrets are not included.', 'ncdlabs-site-access-policies'),
                'severity' => 'info',
                'dismissible' => true,
            ],
            'diagnostics.live_on' => [
                'title' => __('Live Tracing Is On', 'ncdlabs-site-access-policies'),
                'body' => __('Temporary — turn it off when finished.', 'ncdlabs-site-access-policies'),
                'severity' => 'info',
                'dismissible' => false,
            ],
            'upgrade.feature' => [
                'title' => __('Available in Premium', 'ncdlabs-site-access-policies'),
                'body' => __('Install the Premium companion from ncdLabs. It is separate from the free plugin.', 'ncdlabs-site-access-policies'),
                'cta' => __('Learn more', 'ncdlabs-site-access-policies'),
                'severity' => 'info',
                'dismissible' => true,
            ],
            'trace.outcome.allow' => [
                'title' => __('Access Allowed', 'ncdlabs-site-access-policies'),
                'body' => __('The Evaluation Trace shows why this request was granted.', 'ncdlabs-site-access-policies'),
                'severity' => 'success',
                'dismissible' => true,
            ],
            'trace.outcome.deny' => [
                'title' => __('Access Denied', 'ncdlabs-site-access-policies'),
                'body' => __('The Evaluation Trace shows why this request was blocked.', 'ncdlabs-site-access-policies'),
                'severity' => 'danger',
                'dismissible' => true,
            ],
            'trace.outcome.challenge' => [
                'title' => __('Challenge Required', 'ncdlabs-site-access-policies'),
                'body' => __('Authentication must complete before access continues.', 'ncdlabs-site-access-policies'),
                'severity' => 'warning',
                'dismissible' => true,
            ],
            'save.success' => [
                'title' => __('Saved', 'ncdlabs-site-access-policies'),
                'body' => __('Your changes are stored. You’re good to continue.', 'ncdlabs-site-access-policies'),
                'severity' => 'success',
                'dismissible' => true,
            ],
        ];
    }
    /**
     * Flat key → translated string map for wp_localize_script.
     *
     * @return array<string, string>
     */
    public function localizedFlat(): array
    {
        $out = [];
        foreach ($this->all() as $key => $def) {
            $out[$key . '.title'] = $def['title'];
            $out[$key . '.body'] = $def['body'];
            if (isset($def['cta'])) {
                $out[$key . '.cta'] = $def['cta'];
            }
        }

        return $out;
    }
    /**
     * @return MessageDef|null
     */
    public function get(string $key): ?array
    {
        return $this->all()[$key] ?? null;
    }
}
