import { Button } from '../ui/Button';
import type { ChecklistItem } from './types';
import { __, _n, sprintf } from '../../lib/i18n';

type Props = {
  items: ChecklistItem[];
  onAction?: (href: string) => void;
};

export function ChecklistWidget({ items, onAction }: Props) {
  const remaining = items.filter((item) => item.status !== 'ok').length;

  return (
    <section className="wpapm-panel" aria-label={__('Protection Checklist', 'ncdlabs-site-access-policies')} data-widget-id="checklist">
      <h2 className="wpapm-section-title">{__('Protection Checklist', 'ncdlabs-site-access-policies')}</h2>
      <p className="wpapm-section-lead">
        {remaining === 0
          ? __('All best-practice checks look complete.', 'ncdlabs-site-access-policies')
          : sprintf(_n('%d item remaining.', '%d items remaining.', remaining, 'ncdlabs-site-access-policies'), remaining)}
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
                  <span className="wpapm-sr-only">{ok ? __(' complete', 'ncdlabs-site-access-policies') : __(' incomplete', 'ncdlabs-site-access-policies')}</span>
                </p>
                <p className="wpapm-dash-checklist__detail">{item.detail}</p>
                {!ok && item.action && onAction ? (
                  <div className="wpapm-dash-checklist__action">
                    <Button variant="tertiary" size="compact" onClick={() => onAction(item.action!.href)}>
                      {item.action.label}
                    </Button>
                  </div>
                ) : null}
              </div>
            </li>
          );
        })}
      </ul>
    </section>
  );
}
