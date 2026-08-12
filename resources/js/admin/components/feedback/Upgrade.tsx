import { PepperGuide } from '../Pepper';
import { isPepperGuidanceEnabled } from '../../lib/pepper/preferences';
import { upgradeUrl } from '../../lib/features';
import { EditionBadge } from '../ui/EditionBadge';
import { __ } from '../../lib/i18n';

type Props = {
  edition: string;
  url?: string;
};

/** CTA when a Premium companion feature is missing. */
export function Upgrade({ edition, url }: Props) {
  const href = url || upgradeUrl(edition);
  if (isPepperGuidanceEnabled()) {
    return (
      <div className="wpapm-upgrade">
        <PepperGuide
          context={{ page: 'upgrade', premiumRequired: true, edition }}
          onCta={() => window.open(href, '_blank', 'noopener,noreferrer')}
          size="medium"
        />
      </div>
    );
  }
  return (
    <div className="wpapm-upgrade">
      <h3 className="wpapm-section-title wpapm-label-with-edition">
        {__('Available in Premium', 'ncdlabs-site-access-policies')}
        <EditionBadge edition={edition} />
      </h3>
      <p>
        {__(
          'This comes from the Premium companion plugin from ncdLabs — not the free WordPress.org plugin.',
          'ncdlabs-site-access-policies'
        )}
      </p>
      <p>
        <a className="button button-primary" href={href} target="_blank" rel="noopener noreferrer">
          {__('Learn about Premium', 'ncdlabs-site-access-policies')}
        </a>
      </p>
    </div>
  );
}
