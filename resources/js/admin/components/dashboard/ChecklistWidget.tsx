import type { ChecklistItem } from './types';
import { __ } from '../../lib/i18n';

type Props = {
  items: ChecklistItem[];
};

export function ChecklistWidget({ items }: Props) {
  const remaining = items.filter((item) => item.status !== 'ok').length;

  return (
    <section className="wpapm-panel" aria-label={__('Protection checklist', 'ncdlabs-site-access-policies')} data-widget-id="checklist">
      <h2 className="wpapm-section-title">{__('Protection checklist', 'ncdlabs-site-access-policies')}</h2>
      <p className="wpapm-section-lead">
        {remaining === 0
          ? 'All best-practice checks look complete.'
          : `${remaining} item${remaining === 1 ? '' : 's'} remaining.`}
      </p>
      <ul className="wpapm-dash-checklist">
        {items.map((item) => {
          const ok = item.status === 'ok';
          return (
            <li
              key={item.id}
              className={`wpapm-dash-checklist__item${ok ? ' wpapm-dash-checklist__item--ok' : ''}`}
            >
              <span className="wpapm-dash-checklist__mark" aria-hidden="true">
                {ok ? '✓' : '!'}
              </span>
              <div>
                <p className="wpapm-dash-checklist__label">
                  {item.label}
                  <span className="wpapm-sr-only">{ok ? ' complete' : ' incomplete'}</span>
                </p>
                <p className="wpapm-dash-checklist__detail">{item.detail}</p>
              </div>
            </li>
          );
        })}
      </ul>
    </section>
  );
}
