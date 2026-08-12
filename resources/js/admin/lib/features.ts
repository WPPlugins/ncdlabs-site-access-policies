import { __, sprintf } from './i18n';
/** Premium feature keys registered by the companion plugin via AddonRegistry. */

export type PremiumFeature =
  | 'access_groups'
  | 'email_domains'
  | 'verified_email'
  | 'appearance_profiles'
  | 'advanced_notifications'
  | 'full_import_export'
  | 'passkeys'
  | 'policy_templates'
  | 'white_label'
  | 'cloud_client'
  | 'identity_providers'
  | 'scim'
  | 'siem'
  | 'compliance';

export type PremiumTier = 'pro' | 'agency' | 'enterprise';

const FEATURE_TIER: Record<string, PremiumTier> = {
  access_groups: 'pro',
  email_domains: 'pro',
  verified_email: 'pro',
  appearance_profiles: 'pro',
  advanced_notifications: 'pro',
  full_import_export: 'pro',
  passkeys: 'pro',
  policy_templates: 'agency',
  white_label: 'agency',
  cloud_client: 'agency',
  identity_providers: 'enterprise',
  scim: 'enterprise',
  siem: 'enterprise',
  compliance: 'enterprise',
};

/** Map feature keys, nav badges (Pro/Ent/Agency), or SKU strings to a purchase-page tier. */
export function normalizePremiumTier(value: string): PremiumTier {
  const v = value.trim().toLowerCase();
  if (v === 'agency') {
    return 'agency';
  }
  if (v === 'enterprise' || v === 'ent') {
    return 'enterprise';
  }
  return 'pro';
}

export function featureTier(feature: PremiumFeature | string): PremiumTier {
  return FEATURE_TIER[feature] ?? 'pro';
}

export function premiumTierLabel(tier: PremiumTier): string {
  if (tier === 'agency') {
    return __('Agency', 'ncdlabs-site-access-policies');
  }
  if (tier === 'enterprise') {
    return __('Enterprise', 'ncdlabs-site-access-policies');
  }
  return __('Pro', 'ncdlabs-site-access-policies');
}

export function enabledFeatures(): string[] {
  const features = typeof window !== 'undefined' ? window.wpapmAdmin?.features : undefined;
  return Array.isArray(features) ? features : [];
}

export function hasFeature(feature: PremiumFeature | string): boolean {
  return enabledFeatures().includes(feature);
}

export function hasAnyFeature(...features: Array<PremiumFeature | string>): boolean {
  return features.some((feature) => hasFeature(feature));
}

export function featureTierLabel(feature: PremiumFeature | string): string {
  return FEATURE_TIER[feature] ? premiumTierLabel(featureTier(feature)) : __('Premium', 'ncdlabs-site-access-policies');
}

/** Label for Premium-only options (tier name from AddonRegistry SKU). */
export function companionRequirementLabel(feature: PremiumFeature | string): string {
  return sprintf(
    /* translators: %s: Premium edition name (Pro/Agency/Enterprise) */
    __('Premium (%s)', 'ncdlabs-site-access-policies'),
    featureTierLabel(feature)
  );
}

export function upgradeUrl(tier = ''): string {
  const base =
    (typeof window !== 'undefined' && window.wpapmAdmin?.upgradeUrl) ||
    'https://ncdlabs.com/ncdlabs-site-access-policies/learn-more/';
  if (!tier) {
    return base;
  }
  try {
    const url = new URL(base);
    if (!url.searchParams.has('tier')) {
      url.searchParams.set('tier', tier.toLowerCase());
    }
    return url.toString();
  } catch {
    return base;
  }
}
