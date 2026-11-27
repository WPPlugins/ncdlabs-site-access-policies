import { Button } from '../ui/Button';
import { EmptyState } from '../feedback/EmptyState';
import type { ActivityItem } from './types';
import { __, sprintf } from '../../lib/i18n';

type Props = {
  items: ActivityItem[];
  onOpenAudit: () => void;
};

export function ActivityTimelineWidget({ items, onOpenAudit }: Props) {
  return (
    <section className="wpapm-panel" aria-label={__('Activity Timeline', 'ncdlabs-site-access-policies')} data-widget-id="activity">
      <h2 className="wpapm-section-title">{__('Activity Timeline', 'ncdlabs-site-access-policies')}</h2>
      <p className="wpapm-section-lead">{__('Recent policy, authentication, and admin changes.', 'ncdlabs-site-access-policies')}</p>

      {items.length === 0 ? (
        <EmptyState
          title={__('No Recent Activity', 'ncdlabs-site-access-policies')}
          pose="standingBy"
          compact
          primaryAction={{ label: __('Open audit log', 'ncdlabs-site-access-policies'), onClick: onOpenAudit }}
        >
          {__('When policies change or someone authenticates, events appear here in plain language.', 'ncdlabs-site-access-policies')}
        </EmptyState>
      ) : (
        <>
          <ol className="wpapm-dash-timeline">
            {items.map((item) => {
              const who =
                item.user_login ?? (item.user_id != null
                  ? sprintf(__('User #%d', 'ncdlabs-site-access-policies'), item.user_id)
                  : __('System', 'ncdlabs-site-access-policies'));
              return (
                <li key={item.id} className="wpapm-dash-timeline__item">
                  <p className="wpapm-dash-timeline__label">{item.label}</p>
                  <p className="wpapm-dash-timeline__meta">
                    {item.created_at}
                    {' · '}
                    {who}
                    {item.result ? ` · ${item.result}` : ''}
                  </p>
                </li>
              );
            })}
          </ol>
          <div className="wpapm-actions wpapm-actions--end">
            <Button variant="secondary" onClick={onOpenAudit}>
              {__('Open audit log', 'ncdlabs-site-access-policies')}
            </Button>
          </div>
        </>
      )}
    </section>
  );
}
