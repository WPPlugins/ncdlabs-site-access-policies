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
  access_groups: 'Pro',
  email_domains: 'Pro',
  verified_email: 'Pro',
  appearance_profiles: 'Pro',
  advanced_notifications: 'Pro',
  full_import_export: 'Pro',
  policy_templates: 'Agency',
  white_label: 'Agency',
  cloud_client: 'Agency',
  identity_providers: 'Enterprise',
  scim: 'Enterprise',
  siem: 'Enterprise',
  compliance: 'Enterprise',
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
  return TIER_LABEL[feature] ?? 'Premium';
}

/** Label for Premium-only options (tier name from AddonRegistry SKU). */
export function companionRequirementLabel(feature: PremiumFeature | string): string {
  return `Premium (${featureTierLabel(feature)})`;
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
