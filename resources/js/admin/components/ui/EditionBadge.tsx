import type { MouseEvent, ReactNode } from 'react';
import { __, sprintf } from '../../lib/i18n';
import {
  featureTier,
  normalizePremiumTier,
  premiumTierLabel,
  upgradeUrl,
  type PremiumFeature,
  type PremiumTier,
} from '../../lib/features';

type EditionBadgeProps = {
  edition: string | PremiumTier;
  label?: string;
  className?: string;
  compact?: boolean;
};

/** Linked Pro / Agency / Enterprise pill → ncdLabs purchase (learn-more) page for that tier. */
export function EditionBadge({ edition, label, className = '', compact = false }: EditionBadgeProps) {
  const tier = normalizePremiumTier(edition);
  const text = label ?? premiumTierLabel(tier);
  const classes = compact
    ? ['wpapm-nav__badge', className].filter(Boolean).join(' ')
    : ['wpapm-badge', 'wpapm-badge--info', 'wpapm-badge--upgrade', className].filter(Boolean).join(' ');

  return (
    <a
      className={classes}
      href={upgradeUrl(tier)}
      target="_blank"
      rel="noopener noreferrer"
      aria-label={sprintf(
        /* translators: %s: Premium edition name (Pro/Agency/Enterprise) */
        __('Purchase %s', 'ncdlabs-site-access-policies'),
        premiumTierLabel(tier)
      )}
      onClick={(e: MouseEvent) => e.stopPropagation()}
    >
      {text}
    </a>
  );
}

type GatedCheckboxProps = {
  available: boolean;
  feature: PremiumFeature | string;
  checked: boolean;
  onChange: () => void;
  children: ReactNode;
  disabled?: boolean;
};

/** Checkbox plus a purchase pill when the Premium feature is locked. */
export function GatedCheckbox({ available, feature, checked, onChange, children, disabled = false }: GatedCheckboxProps) {
  const isDisabled = !available || disabled;
  return (
    <div className="wpapm-checkbox-with-edition">
      <label className={`wpapm-checkbox${isDisabled ? ' wpapm-checkbox--disabled' : ''}`}>
        <input
          type="checkbox"
          checked={checked && available}
          disabled={isDisabled}
          aria-disabled={isDisabled}
          onChange={() => {
            if (isDisabled) {
              return;
            }
            onChange();
          }}
        />
        {children}
      </label>
      {!available ? <EditionBadge edition={featureTier(feature)} /> : null}
    </div>
  );
}

export function LockedEditionPills({ editions }: { editions: Array<string | null | undefined> }) {
  const unique: PremiumTier[] = [];
  const seen = new Set<string>();
  for (const raw of editions) {
    if (!raw) {
      continue;
    }
    const tier = normalizePremiumTier(raw);
    if (seen.has(tier)) {
      continue;
    }
    seen.add(tier);
    unique.push(tier);
  }
  if (unique.length === 0) {
    return null;
  }
  return (
    <span className="wpapm-edition-pills">
      {unique.map((tier) => (
        <EditionBadge key={tier} edition={tier} />
      ))}
    </span>
  );
}
