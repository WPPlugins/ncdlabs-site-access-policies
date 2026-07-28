import { PepperGuide } from '../Pepper';
import { isPepperGuidanceEnabled } from '../../lib/pepper/preferences';
import { upgradeUrl } from '../../lib/features';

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
      <h3 className="wpapm-section-title">Available in Premium ({edition})</h3>
      <p>
        This comes from the Premium companion plugin from ncdLabs — not the free WordPress.org plugin.
      </p>
      <p>
        <a className="button button-primary" href={href} target="_blank" rel="noopener noreferrer">
          Learn about Premium
        </a>
      </p>
    </div>
  );
}
