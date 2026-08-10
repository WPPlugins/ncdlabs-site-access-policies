import { Button } from '../ui/Button';
import type { DashboardAction } from './types';
import { __ } from '../../lib/i18n';

type Props = {
  actions: DashboardAction[];
  onAction: (href: string) => void;
};

export function QuickActionsWidget({ actions, onAction }: Props) {
  if (actions.length === 0) return null;

  return (
    <section aria-label={__('Quick actions', 'ncdlabs-site-access-policies')} data-widget-id="quick_actions">
      <h2 className="wpapm-section-title">{__('Quick actions', 'ncdlabs-site-access-policies')}</h2>
      <p className="wpapm-section-lead">{__('Common workflows for this site’s current state.', 'ncdlabs-site-access-policies')}</p>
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
