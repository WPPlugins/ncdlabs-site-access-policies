import { Button } from '../ui/Button';
import { PepperMascot } from '../Pepper';
import { pepperMessage, type PepperMessageKey } from '../../lib/pepper/messages';
import { __ } from '../../lib/i18n';

type Props = {
  messageKey: string;
  upgrade?: { title: string; body: string; href: string } | null;
  action?: { label: string; href: string } | null;
  onAction?: (href: string) => void;
};

export function SecurityTipWidget({ messageKey, upgrade, action, onAction }: Props) {
  const tip = pepperMessage(messageKey as PepperMessageKey);

  return (
    <section className="wpapm-panel" aria-label={__('Security tip', 'ncdlabs-site-access-policies')} data-widget-id="security_tip">
      <h2 className="wpapm-section-title">{__('Insights & Tips', 'ncdlabs-site-access-policies')}</h2>
      <p className="wpapm-section-lead">{__('One short tip from PePper.', 'ncdlabs-site-access-policies')}</p>
      <div className="wpapm-dash-tip">
        <PepperMascot pose="explain" size="medium" decorative />
        <div>
          <p className="wpapm-dash-tip__title">{tip.title}</p>
          <p className="wpapm-dash-tip__body">{tip.body}</p>
        </div>
      </div>
      {action && onAction ? (
        <div className="wpapm-actions">
          <Button variant="secondary" onClick={() => onAction(action.href)}>
            {action.label}
          </Button>
        </div>
      ) : null}
      {upgrade ? (
        <div className="wpapm-upgrade wpapm-dash-upgrade">
          <p className="wpapm-dash-tip__title">{upgrade.title}</p>
          <p className="wpapm-dash-tip__body">{upgrade.body}</p>
          <div className="wpapm-actions">
            <a className="wpapm-btn wpapm-btn--secondary" href={upgrade.href} target="_blank" rel="noreferrer">
              {__('Learn more', 'ncdlabs-site-access-policies')}
            </a>
          </div>
        </div>
      ) : null}
    </section>
  );
}
