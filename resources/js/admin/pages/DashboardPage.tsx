import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { api } from '../lib/api';
import { PageHeader } from '../components/layout/PageHeader';
import { Alert } from '../components/feedback/Alert';
import { Button } from '../components/ui/Button';
import {
  ActivityTimelineWidget,
  ChecklistWidget,
  DashboardSkeleton,
  HealthCardsWidget,
  RecommendationsWidget,
  SecurityTipWidget,
  StatusHeroWidget,
  type DashboardData,
} from '../components/dashboard';
import { __ } from '../lib/i18n';
import { openSafeExternalUrl, safeInternalPath } from '../lib/safeNavigation';

function isUrgent(maturity: string): boolean {
  return maturity === 'critical' || maturity === 'needs_attention';
}

export function DashboardPage() {
  const navigate = useNavigate();
  const [data, setData] = useState<DashboardData | null>(null);
  const [error, setError] = useState('');

  useEffect(() => {
    api<DashboardData>('/dashboard')
      .then(setData)
      .catch((e: Error) => setError(e.message));
  }, []);

  const go = (href: string) => {
    if (href.startsWith('http://') || href.startsWith('https://')) {
      openSafeExternalUrl(href);
      return;
    }
    const path = safeInternalPath(href.startsWith('/') ? href : `/${href}`);
    if (path) navigate(path);
  };

  if (error) {
    return (
      <Alert variant="danger" title={__('Could not load dashboard', 'ncdlabs-site-access-policies')} role="alert">
        {error}
      </Alert>
    );
  }

  if (!data) {
    return <DashboardSkeleton />;
  }

  const urgent = isUrgent(data.maturity);

  return (
    <>
      <PageHeader
        title={__('Security Dashboard', 'ncdlabs-site-access-policies')}
        description={__('Is the site protected, what needs attention, and what to do next.', 'ncdlabs-site-access-policies')}
        primaryAction={
          <Button onClick={() => go(data.primary_action.href)}>{data.primary_action.label}</Button>
        }
        status={<span className="wpapm-badge">{data.license.edition}</span>}
      />

      <div className="wpapm-dashboard">
        <div className="wpapm-dashboard__top">
          <RecommendationsWidget recommendations={data.recommendations} elevate={urgent} />
          <SecurityTipWidget
            messageKey={data.tip.message_key}
            upgrade={data.upgrade}
            action={data.tip.action ?? null}
            onAction={go}
          />
        </div>

        <StatusHeroWidget data={data} onAction={go} />

        <HealthCardsWidget cards={data.health_cards} onAction={go} />

        <ChecklistWidget items={data.checklist} onAction={go} />
        <ActivityTimelineWidget items={data.activity} onOpenAudit={() => go('/audit')} />
      </div>
    </>
  );
}
