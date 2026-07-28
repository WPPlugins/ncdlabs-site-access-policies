import { Button } from '../ui/Button';
import type { DashboardAction } from './types';

type Props = {
  actions: DashboardAction[];
  onAction: (href: string) => void;
};

export function QuickActionsWidget({ actions, onAction }: Props) {
  if (actions.length === 0) return null;

  return (
    <section aria-label="Quick actions" data-widget-id="quick_actions">
      <h2 className="wpapm-section-title">Quick actions</h2>
      <p className="wpapm-section-lead">Common workflows for this site’s current state.</p>
      <div className="wpapm-dash-quick">
        {actions.map((action) => (
          <Button
            key={action.id ?? action.href}
            variant="secondary"
            onClick={() => onAction(action.href)}
          >
            {action.label}
          </Button>
        ))}
      </div>
    </section>
  );
}
