import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { api } from '../lib/api';
import { Alert } from '../components/feedback/Alert';
import { TableSkeleton } from '../components/feedback/Skeleton';
import { Button } from '../components/ui/Button';
import { Badge } from '../components/ui/StatusBadge';
import { PepperMascot } from '../components/Pepper';
import { useToast } from '../components/providers/ToastProvider';
import { __ } from '../lib/i18n';
import { openSafeExternalUrl, safeInternalPath } from '../lib/safeNavigation';

type Autofix = {
  available?: boolean;
  id?: string;
  label?: string;
  description?: string;
  destructive?: boolean;
};

type AlertDetail = {
  id: string;
  code: string;
  title: string;
  summary: string;
  message: string;
  severity: string;
  policy_id?: number | null;
  explanation: string[];
  impact: string;
  steps: string[];
  autofix?: Autofix | null;
  edit_path?: string | null;
  docs_url?: string | null;
  docs_label?: string | null;
  resolved?: boolean;
};

export function AlertDetailPage() {
  const { id = '' } = useParams();
  const navigate = useNavigate();
  const toast = useToast();
  const [data, setData] = useState<AlertDetail | null>(null);
  const [error, setError] = useState('');
  const [resolved, setResolved] = useState(false);
  const [busy, setBusy] = useState(false);

  const load = () => {
    setError('');
    api<AlertDetail>(`/alerts/${encodeURIComponent(id)}`)
      .then((alert) => {
        setData({
          ...alert,
          explanation: Array.isArray(alert?.explanation) ? alert.explanation.filter((item) => typeof item === 'string') : [],
          steps: Array.isArray(alert?.steps) ? alert.steps.filter((item) => typeof item === 'string') : [],
          autofix: alert?.autofix && typeof alert.autofix === 'object' ? alert.autofix : null,
        });
        setResolved(false);
      })
      .catch((e: Error) => {
        if (e.message.toLowerCase().includes('resolved') || e.message.toLowerCase().includes('not found')) {
          setResolved(true);
          setData(null);
          setError('');
          return;
        }
        setError(e.message);
      });
  };

  useEffect(load, [id]);

  const goBack = () => navigate('/');

  const openDocs = (url: string) => {
    openSafeExternalUrl(url);
  };

  const applyFix = async () => {
    if (!data?.autofix?.available) return;

    setBusy(true);
    try {
      const result = await api<{ ok: boolean; message: string; alert: AlertDetail | null }>(
        `/alerts/${encodeURIComponent(id)}/fix`,
        { method: 'POST', body: '{}' },
      );
      if (!result.ok) {
        throw new Error(result.message || __('Fix failed', 'ncdlabs-site-access-policies'));
      }
      toast.push({ title: __('Fixed', 'ncdlabs-site-access-policies'), message: result.message, variant: 'success' });
      if (result.alert) {
        setData(result.alert);
      } else {
        setResolved(true);
        setData(null);
      }
    } catch (e) {
      toast.push({
        title: __('Could not apply fix', 'ncdlabs-site-access-policies'),
        message: e instanceof Error ? e.message : __('Unexpected error', 'ncdlabs-site-access-policies'),
        variant: 'danger',
      });
    } finally {
      setBusy(false);
    }
  };

  if (error) {
    return (
      <article className="wpapm-alert-coach">
        <div className="wpapm-alert-coach__stage">
          <PepperMascot pose="concerned" size="large" alt={__('PePper looking concerned', 'ncdlabs-site-access-policies')} />
          <div className="wpapm-alert-coach__intro">
            <h1 className="wpapm-alert-coach__title">{__('Could not load this alert', 'ncdlabs-site-access-policies')}</h1>
            <p className="wpapm-alert-coach__lead">{error}</p>
          </div>
        </div>
        <footer className="wpapm-alert-coach__footer">
          <div className="wpapm-actions wpapm-actions--spread">
            <Button variant="secondary" onClick={goBack}>
              {__('Cancel', 'ncdlabs-site-access-policies')}
            </Button>
            <Button onClick={load}>{__('Try again', 'ncdlabs-site-access-policies')}</Button>
          </div>
        </footer>
      </article>
    );
  }

  if (resolved) {
    return (
      <article className="wpapm-alert-coach wpapm-alert-coach--resolved">
        <div className="wpapm-alert-coach__stage">
          <PepperMascot pose="success" size="large" alt={__('PePper giving a thumbs up', 'ncdlabs-site-access-policies')} />
          <div className="wpapm-alert-coach__intro">
            <p className="wpapm-alert-coach__eyebrow">{__('All clear', 'ncdlabs-site-access-policies')}</p>
            <h1 className="wpapm-alert-coach__title">{__('This alert is resolved', 'ncdlabs-site-access-policies')}</h1>
            <p className="wpapm-alert-coach__lead">
              {__('This configuration issue was fixed or no longer applies.', 'ncdlabs-site-access-policies')}
            </p>
          </div>
        </div>
        <footer className="wpapm-alert-coach__footer">
          <div className="wpapm-actions wpapm-actions--spread">
            <Button variant="secondary" onClick={() => navigate('/diagnostics')}>
              {__('Diagnostics', 'ncdlabs-site-access-policies')}
            </Button>
            <Button onClick={goBack}>{__('Back to Dashboard', 'ncdlabs-site-access-policies')}</Button>
          </div>
        </footer>
      </article>
    );
  }

  if (!data) {
    return (
      <article className="wpapm-alert-coach">
        <TableSkeleton rows={4} />
      </article>
    );
  }

  const autofix = data.autofix?.available ? data.autofix : null;
  const docsUrl = data.docs_url?.trim() || '';
  const guideOnly = !autofix && Boolean(docsUrl);
  const canEdit = !autofix && !guideOnly && Boolean(data.edit_path);
  const fixVariant = autofix?.destructive ? 'danger' : 'primary';
  const isCritical = data.severity === 'critical';
  const severityLabel = isCritical
    ? __('Critical', 'ncdlabs-site-access-policies')
    : __('Warning', 'ncdlabs-site-access-policies');
  const severityTone = isCritical ? 'danger' : 'warning';

  return (
    <article className="wpapm-alert-coach" aria-labelledby="wpapm-alert-coach-title">
      <div className="wpapm-alert-coach__stage">
        <div className="wpapm-alert-coach__mascot">
          <PepperMascot pose="concerned" size="large" alt={__('PePper explaining a critical alert', 'ncdlabs-site-access-policies')} />
        </div>
        <div className="wpapm-alert-coach__intro">
          <div className="wpapm-alert-coach__badges">
            <Badge tone={severityTone}>{severityLabel}</Badge>
            {autofix ? <Badge tone="info">{__('Auto-fix ready', 'ncdlabs-site-access-policies')}</Badge> : null}
            {guideOnly ? <Badge tone="neutral">{__('Manual setup', 'ncdlabs-site-access-policies')}</Badge> : null}
            {data.policy_id ? <Badge tone="neutral">Policy #{data.policy_id}</Badge> : null}
          </div>
          <p className="wpapm-alert-coach__eyebrow">
            {isCritical
              ? __('PePper found a problem', 'ncdlabs-site-access-policies')
              : __('PePper spotted a warning', 'ncdlabs-site-access-policies')}
          </p>
          <h1 id="wpapm-alert-coach-title" className="wpapm-alert-coach__title">
            {data.title}
          </h1>
          <p className="wpapm-alert-coach__lead">{data.summary}</p>
        </div>
      </div>

      <div className="wpapm-alert-coach__body">
        <section className="wpapm-alert-coach__section">
          <h2 className="wpapm-alert-coach__section-title">{__("What's going on", 'ncdlabs-site-access-policies')}</h2>
          <p className="wpapm-alert-coach__copy">{data.message}</p>
          {data.explanation.slice(1).map((paragraph, index) => (
            <p key={`explain-${index}`} className="wpapm-alert-coach__copy">
              {paragraph}
            </p>
          ))}
        </section>

        <section className="wpapm-alert-coach__section">
          <h2 className="wpapm-alert-coach__section-title">{__('Why it matters', 'ncdlabs-site-access-policies')}</h2>
          <p className="wpapm-alert-coach__copy">{data.impact}</p>
        </section>

        <section className="wpapm-alert-coach__section">
          <h2 className="wpapm-alert-coach__section-title">
            {autofix ? 'What Fix does' : 'How to fix it'}
          </h2>
          {autofix ? (
            <p className="wpapm-alert-coach__copy">{autofix.description}</p>
          ) : (
            <>
              {guideOnly ? (
                <p className="wpapm-alert-coach__copy">
                  PePper can’t install an SSL certificate on your server. Start with these steps,
                  then use the Let’s Encrypt guide if you need more detail.
                </p>
              ) : (
                <p className="wpapm-alert-coach__copy">
                  {__('PePper can’t apply this change for you. Here’s what to do:', 'ncdlabs-site-access-policies')}
                </p>
              )}
              <ol className="wpapm-alert-coach__steps">
                {data.steps.map((step, index) => (
                  <li key={`step-${index}`}>{step}</li>
                ))}
              </ol>
              {docsUrl ? (
                <p className="wpapm-alert-coach__copy">
                  <button
                    type="button"
                    className="wpapm-alert-coach__docs-link"
                    onClick={() => openDocs(docsUrl)}
                  >
                    {data.docs_label || 'Open the full guide'}
                  </button>
                </p>
              ) : null}
            </>
          )}
          {!autofix && !docsUrl && !data.edit_path ? (
            <Alert variant="info" compact>
              {__('Check Diagnostics if you want more detail about this environment.', 'ncdlabs-site-access-policies')}
            </Alert>
          ) : null}
        </section>
      </div>

      <footer className="wpapm-alert-coach__footer">
        <div className="wpapm-actions wpapm-actions--spread">
          <Button variant="secondary" onClick={goBack} disabled={busy}>
            {__('Cancel', 'ncdlabs-site-access-policies')}
          </Button>
          {autofix ? (
            <Button variant={fixVariant} loading={busy} disabled={busy} onClick={() => void applyFix()}>
              {__('Fix', 'ncdlabs-site-access-policies')}
            </Button>
          ) : null}
          {guideOnly ? (
            <Button onClick={() => openDocs(docsUrl)}>
              {data.docs_label || 'Open guide'}
            </Button>
          ) : null}
          {canEdit ? (
            <Button onClick={() => { const path = safeInternalPath(data.edit_path); if (path) navigate(path); }}>{__('Edit policy', 'ncdlabs-site-access-policies')}</Button>
          ) : null}
        </div>
      </footer>
    </article>
  );
}
