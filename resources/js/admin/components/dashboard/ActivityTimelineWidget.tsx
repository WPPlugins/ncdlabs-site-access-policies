import { Button } from '../ui/Button';
import { EmptyState } from '../feedback/EmptyState';
import type { ActivityItem } from './types';

type Props = {
  items: ActivityItem[];
  onOpenAudit: () => void;
};

export function ActivityTimelineWidget({ items, onOpenAudit }: Props) {
  return (
    <section className="wpapm-panel" aria-label="Activity timeline" data-widget-id="activity">
      <h2 className="wpapm-section-title">Activity</h2>
      <p className="wpapm-section-lead">Recent policy, authentication, and admin changes.</p>

      {items.length === 0 ? (
        <EmptyState
          title="No recent activity"
          pose="standingBy"
          compact
          primaryAction={{ label: 'Open audit log', onClick: onOpenAudit }}
        >
          When policies change or someone authenticates, events appear here in plain language.
        </EmptyState>
      ) : (
        <>
          <ol className="wpapm-dash-timeline">
            {items.map((item) => {
              const who =
                item.user_login ?? (item.user_id != null ? `User #${item.user_id}` : 'System');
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
              Open audit log
            </Button>
          </div>
        </>
      )}
    </section>
  );
}
