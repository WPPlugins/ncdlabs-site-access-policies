import { __, sprintf } from './i18n';
/** Premium feature keys registered by the companion plugin via AddonRegistry. */

export type PremiumFeature =
  | 'access_groups'
  | 'email_domains'
  | 'verified_email'
  | 'appearance_profiles'
  | 'advanced_notifications'
  | 'full_import_export'
  | 'policy_templates'
  | 'white_label'
  | 'cloud_client'
  | 'identity_providers'
  | 'scim'
  | 'siem'
  | 'compliance';

const TIER_LABEL: Record<string, string> = {
  access_groups: __('Pro', 'ncdlabs-site-access-policies'),
  email_domains: __('Pro', 'ncdlabs-site-access-policies'),
  verified_email: __('Pro', 'ncdlabs-site-access-policies'),
  appearance_profiles: __('Pro', 'ncdlabs-site-access-policies'),
  advanced_notifications: __('Pro', 'ncdlabs-site-access-policies'),
  full_import_export: __('Pro', 'ncdlabs-site-access-policies'),
  policy_templates: __('Agency', 'ncdlabs-site-access-policies'),
  white_label: __('Agency', 'ncdlabs-site-access-policies'),
  cloud_client: __('Agency', 'ncdlabs-site-access-policies'),
  identity_providers: __('Enterprise', 'ncdlabs-site-access-policies'),
  scim: __('Enterprise', 'ncdlabs-site-access-policies'),
  siem: __('Enterprise', 'ncdlabs-site-access-policies'),
  compliance: __('Enterprise', 'ncdlabs-site-access-policies'),
};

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
  return TIER_LABEL[feature] ?? __('Premium', 'ncdlabs-site-access-policies');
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
