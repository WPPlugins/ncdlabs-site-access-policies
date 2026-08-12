/** PePper message keys — English fallbacks; PHP __() overrides via wpapmAdmin.pepper.messages */
export type PepperMessageKey =
  | 'ui.dismiss'
  | 'dashboard.onboarding'
  | 'dashboard.empty_policies'
  | 'dashboard.hero.new_install'
  | 'dashboard.hero.setup'
  | 'dashboard.hero.healthy'
  | 'dashboard.hero.critical'
  | 'dashboard.hero.attention'
  | 'dashboard.hero.observe'
  | 'dashboard.tip.passkeys'
  | 'dashboard.tip.observe'
  | 'dashboard.tip.simulator'
  | 'dashboard.tip.recovery'
  | 'dashboard.tip.https'
  | 'dashboard.recommendations.empty'
  | 'setup.welcome'
  | 'setup.success'
  | 'policy.wizard_complete'
  | 'policy.validation_error'
  | 'simulator.idle'
  | 'simulator.running'
  | 'simulator.allowed'
  | 'simulator.denied'
  | 'simulator.challenge'
  | 'diagnostics.healthy'
  | 'diagnostics.issues'
  | 'diagnostics.explain'
  | 'diagnostics.live_on'
  | 'upgrade.feature'
  | 'trace.outcome.allow'
  | 'trace.outcome.deny'
  | 'trace.outcome.challenge'
  | 'save.success';

export type PepperMessageDef = {
  title: string;
  body: string;
  cta?: string;
  severity: 'info' | 'success' | 'warning' | 'danger';
  dismissible: boolean;
};

/** Stable defaults — never inline ad-hoc PePper copy in pages. */
export const PEPPER_MESSAGE_DEFAULTS: Record<PepperMessageKey, PepperMessageDef> = {
  'ui.dismiss': {
    title: 'Dismiss',
    body: '',
    severity: 'info',
    dismissible: false,
  },
  'dashboard.onboarding': {
    title: 'Protect This Site',
    body: 'Run the setup assistant to create your first access policy.',
    cta: 'Open setup',
    severity: 'info',
    dismissible: true,
  },
  'dashboard.empty_policies': {
    title: 'No Custom Policies Yet',
    body: 'Policies decide who can reach paths and hosts. Create one when you are ready.',
    cta: 'Create a policy',
    severity: 'info',
    dismissible: true,
  },
  'dashboard.hero.new_install': {
    title: 'Welcome',
    body: 'Set up protection for this site. The setup assistant takes a few steps.',
    cta: 'Open setup',
    severity: 'info',
    dismissible: false,
  },
  'dashboard.hero.setup': {
    title: 'Setup in Progress',
    body: 'Finish the remaining setup steps.',
    cta: 'Continue setup',
    severity: 'info',
    dismissible: false,
  },
  'dashboard.hero.healthy': {
    title: 'Site Protected',
    body: 'Protection is active. Tips stay brief unless something needs attention.',
    severity: 'success',
    dismissible: true,
  },
  'dashboard.hero.critical': {
    title: 'This Needs a Fix',
    body: 'A critical configuration issue needs attention. Review the recommendation first.',
    cta: 'Review',
    severity: 'danger',
    dismissible: false,
  },
  'dashboard.hero.attention': {
    title: 'A Few Steps Left',
    body: 'A few configuration steps remain.',
    cta: 'Review',
    severity: 'warning',
    dismissible: true,
  },
  'dashboard.hero.observe': {
    title: 'Observe Mode',
    body: 'Policies are evaluated without blocking visitors — useful while you validate rules.',
    cta: 'Review policies',
    severity: 'info',
    dismissible: true,
  },
  'dashboard.tip.passkeys': {
    title: 'Passkeys Resist Phishing',
    body: 'Pro passkeys bind credentials to your site origin, so look-alike domains cannot steal them.',
    severity: 'info',
    dismissible: true,
  },
  'dashboard.tip.observe': {
    title: 'Validate Safely',
    body: 'Observe Mode lets you see how policies would apply before you enforce them.',
    severity: 'info',
    dismissible: true,
  },
  'dashboard.tip.simulator': {
    title: 'Test Before You Enforce',
    body: 'The policy simulator uses the same decision pipeline as live traffic — without changing sessions.',
    severity: 'info',
    dismissible: true,
  },
  'dashboard.tip.recovery': {
    title: 'Keep a Recovery Path',
    body: 'Recovery codes or break-glass access prevent lockouts when passkeys or IdP sign-in fail.',
    severity: 'info',
    dismissible: true,
  },
  'dashboard.tip.https': {
    title: 'HTTPS Unlocks Stronger Auth',
    body: 'Secure cookies and WebAuthn passkeys require HTTPS outside local development.',
    severity: 'info',
    dismissible: true,
  },
  'dashboard.recommendations.empty': {
    title: 'No Urgent Recommendations',
    body: 'Critical checks look clear. Review the checklist when you change policies or hosting.',
    severity: 'success',
    dismissible: true,
  },
  'setup.welcome': {
    title: 'Setup Assistant',
    body: 'Pick a recipe, then refine where and who. Changes apply only when you confirm.',
    severity: 'info',
    dismissible: false,
  },
  'setup.success': {
    title: 'Setup Complete',
    body: 'Your protection policy is in place. Refine it anytime from Policies.',
    cta: 'View policies',
    severity: 'success',
    dismissible: true,
  },
  'policy.wizard_complete': {
    title: 'Policy Ready to Activate',
    body: 'Review the summary, run the simulator if you like, then activate when ready.',
    severity: 'info',
    dismissible: true,
  },
  'policy.validation_error': {
    title: 'This Policy Needs a Fix',
    body: 'Check the highlighted fields. PePper points at configuration issues — not secrets.',
    severity: 'warning',
    dismissible: true,
  },
  'simulator.idle': {
    title: 'Try a Request Safely',
    body: 'Simulate a visitor without changing sessions or cookies. Results use the same decision pipeline as live traffic.',
    severity: 'info',
    dismissible: true,
  },
  'simulator.running': {
    title: 'Evaluating…',
    body: 'Uses the same rules as live traffic: conditions, authentication, authorization, and challenge.',
    severity: 'info',
    dismissible: false,
  },
  'simulator.allowed': {
    title: 'Access Would Be Allowed',
    body: 'This test request passed policy evaluation.',
    severity: 'success',
    dismissible: true,
  },
  'simulator.denied': {
    title: 'Access Would Be Denied',
    body: 'Review the timeline and explanation to see which rule blocked the request.',
    severity: 'danger',
    dismissible: true,
  },
  'simulator.challenge': {
    title: 'A Challenge Would Appear',
    body: 'The visitor would need to satisfy authentication before continuing.',
    severity: 'warning',
    dismissible: true,
  },
  'diagnostics.healthy': {
    title: 'Looking Healthy',
    body: 'Core checks passed. Expand technical details only if you need the full details.',
    severity: 'success',
    dismissible: true,
  },
  'diagnostics.issues': {
    title: 'Something Needs Attention',
    body: 'Review warnings below. Enable live tracing temporarily if you need an Evaluation Trace.',
    severity: 'warning',
    dismissible: true,
  },
  'diagnostics.explain': {
    title: 'Here’s What Happened',
    body: 'Built from the Evaluation Trace. Secrets are not included.',
    severity: 'info',
    dismissible: true,
  },
  'diagnostics.live_on': {
    title: 'Live Tracing Is On',
    body: 'Temporary — turn it off when finished.',
    severity: 'info',
    dismissible: false,
  },
  'upgrade.feature': {
    title: 'Available in Premium',
    body: 'Install the Premium companion from ncdLabs. It is separate from the free plugin.',
    cta: 'Learn more',
    severity: 'info',
    dismissible: true,
  },
  'trace.outcome.allow': {
    title: 'Access Allowed',
    body: 'The Evaluation Trace shows why this request was granted.',
    severity: 'success',
    dismissible: true,
  },
  'trace.outcome.deny': {
    title: 'Access Denied',
    body: 'The Evaluation Trace shows why this request was blocked.',
    severity: 'danger',
    dismissible: true,
  },
  'trace.outcome.challenge': {
    title: 'Challenge Required',
    body: 'Authentication must complete before access continues.',
    severity: 'warning',
    dismissible: true,
  },
  'save.success': {
    title: 'Saved',
    body: 'Your changes are stored. You’re good to continue.',
    severity: 'success',
    dismissible: true,
  },
};

export function pepperMessage(key: PepperMessageKey): PepperMessageDef {
  const localized = window.wpapmAdmin?.pepper?.messages;
  const defaults = PEPPER_MESSAGE_DEFAULTS[key];
  if (!localized) return defaults;
  return {
    title: localized[`${key}.title`] ?? defaults.title,
    body: localized[`${key}.body`] ?? defaults.body,
    cta: localized[`${key}.cta`] ?? defaults.cta,
    severity: defaults.severity,
    dismissible: defaults.dismissible,
  };
}
