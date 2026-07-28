import { PepperMascot } from '../Pepper';
import { pepperMessage, type PepperMessageKey } from '../../lib/pepper/messages';

type Props = {
  messageKey: string;
  upgrade?: { title: string; body: string; href: string } | null;
};

export function SecurityTipWidget({ messageKey, upgrade }: Props) {
  const tip = pepperMessage(messageKey as PepperMessageKey);

  return (
    <section className="wpapm-panel" aria-label="Security tip" data-widget-id="security_tip">
      <h2 className="wpapm-section-title">Insights &amp; tips</h2>
      <p className="wpapm-section-lead">One short tip from PePper.</p>
      <div className="wpapm-dash-tip">
        <PepperMascot pose="explain" size="medium" decorative />
        <div>
          <p className="wpapm-dash-tip__title">{tip.title}</p>
          <p className="wpapm-dash-tip__body">{tip.body}</p>
        </div>
      </div>
      {upgrade ? (
        <div className="wpapm-upgrade wpapm-dash-upgrade">
          <p className="wpapm-dash-tip__title">{upgrade.title}</p>
          <p className="wpapm-dash-tip__body">{upgrade.body}</p>
          <div className="wpapm-actions">
            <a className="wpapm-btn wpapm-btn--secondary" href={upgrade.href} target="_blank" rel="noreferrer">
              Learn more
            </a>
          </div>
        </div>
      ) : null}
    </section>
  );
}
