import { useNavigate } from 'react-router-dom';
import { Button } from '../ui/Button';
import { Badge } from '../ui/StatusBadge';
import { PepperMascot } from '../Pepper';
import { pepperMessage } from '../../lib/pepper/messages';
import type { DashboardRecommendation } from './types';
import { __, _n, sprintf } from '../../lib/i18n';

type Props = {
  recommendations: DashboardRecommendation[];
  elevate?: boolean;
};

export function RecommendationsWidget({ recommendations, elevate }: Props) {
  const navigate = useNavigate();
  const empty = pepperMessage('dashboard.recommendations.empty');
  const visibleCount = Math.min(recommendations.length, 3);

  return (
    <section
      className={`wpapm-dash-recs${elevate ? ' wpapm-overview-hero' : ''}`}
      aria-label={__('Security Recommendations', 'ncdlabs-site-access-policies')}
      data-widget-id="recommendations"
    >
      <div className="wpapm-dash-recs__header">
        <div>
          <h2 className="wpapm-section-title">{__('Security Recommendations', 'ncdlabs-site-access-policies')}</h2>
          <p className="wpapm-section-lead">
            {recommendations.length === 0
              ? __('Nothing urgent right now.', 'ncdlabs-site-access-policies')
              : recommendations.length === 1
                ? __('1 item needs attention.', 'ncdlabs-site-access-policies')
                : sprintf(_n('%d highest-priority item.', '%d highest-priority items.', visibleCount, 'ncdlabs-site-access-policies'), visibleCount)}
          </p>
        </div>
        <Button variant="secondary" onClick={() => navigate('/diagnostics')}>
          {__('Open diagnostics', 'ncdlabs-site-access-policies')}
        </Button>
      </div>

      {recommendations.length === 0 ? (
        <div className="wpapm-panel wpapm-dash-tip">
          <PepperMascot pose="protected" size="medium" decorative />
          <div>
            <p className="wpapm-dash-tip__title">{empty.title}</p>
            <p className="wpapm-dash-tip__body">{empty.body}</p>
          </div>
        </div>
      ) : (
        <div className="wpapm-dash-recs__grid">
          {recommendations.slice(0, 3).map((rec) => {
            const href = rec.href ?? (rec.kind === 'critical_alert' ? `/alerts/${encodeURIComponent(rec.id)}` : '/diagnostics');
            return (
              <button
                key={rec.id}
                type="button"
                className="wpapm-card wpapm-card--interactive wpapm-alert-card"
                onClick={() => navigate(href)}
              >
                <div className="wpapm-alert-card__meta">
                  {rec.severity === 'critical' || rec.kind === 'critical_alert' ? (
                    <Badge tone="danger">{__('Critical', 'ncdlabs-site-access-policies')}</Badge>
                  ) : rec.severity === 'warning' ? (
                    <Badge tone="warning">{__('Warning', 'ncdlabs-site-access-policies')}</Badge>
                  ) : (
                    <Badge tone="info">{__('Recommendation', 'ncdlabs-site-access-policies')}</Badge>
                  )}
                  {rec.autofix_available ? <Badge tone="info">{__('Auto-fix', 'ncdlabs-site-access-policies')}</Badge> : null}
                  {!rec.autofix_available && rec.docs_url ? <Badge tone="neutral">{__('Guide', 'ncdlabs-site-access-policies')}</Badge> : null}
                </div>
                <h3 className="wpapm-alert-card__title">{rec.title}</h3>
                <p className="wpapm-alert-card__summary">{rec.summary}</p>
                {rec.why ? <p className="wpapm-dash-rec-card__why">{rec.why}</p> : null}
                {rec.policy_id ? (
                  <p className="wpapm-alert-card__meta-line">{sprintf(__('Policy #%d', 'ncdlabs-site-access-policies'), rec.policy_id)}</p>
                ) : null}
                <span className="wpapm-alert-card__cta">{__('Review & fix', 'ncdlabs-site-access-policies')}</span>
              </button>
            );
          })}
        </div>
      )}
    </section>
  );
}
