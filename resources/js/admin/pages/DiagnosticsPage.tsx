import { useEffect, useMemo, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { api } from '../lib/api';
import { PageHeader } from '../components/layout/PageHeader';
import { Alert } from '../components/feedback/Alert';
import { TableSkeleton } from '../components/feedback/Skeleton';
import { PepperGuide, PepperMascot } from '../components/Pepper';
import type { PepperPose } from '../components/pepper/poses';
import { Button } from '../components/ui/Button';
import { Badge, type BadgeTone } from '../components/ui/StatusBadge';
import { __ } from '../lib/i18n';
import { safeInternalPath } from '../lib/safeNavigation';

type StatusTone = 'ok' | 'warn' | 'fail' | 'info';

type PolicyIssue = {
  policy_id?: number;
  code?: string;
  message?: string;
};

type StagingTip = {
  id?: string;
  severity?: string;
  message?: string;
};

type RecoveryReadiness = {
  recovery_codes?: number;
  break_glass_configured?: boolean;
  break_glass_enabled?: boolean;
  ready?: boolean;
};

type PolicyAnalysis = {
  errors?: PolicyIssue[];
  warnings?: PolicyIssue[];
  can_activate?: boolean;
};

type DiagnosticItem = {
  id: string;
  code?: string;
  title?: string;
  message?: string;
  severity?: 'critical' | 'warning' | string;
  policy_id?: number | null;
  meta?: string | null;
  autofix_available?: boolean;
  href?: string;
  remediate_label?: string;
};

type DiagnosticsData = {
  wordpress_version?: string;
  php_version?: string;
  https?: boolean;
  webauthn_available?: boolean;
  webauthn_ceremony?: string;
  object_cache?: boolean;
  recovery?: RecoveryReadiness;
  policy_analysis?: PolicyAnalysis;
  plugin_version?: string;
  edition?: string;
  staging_recommendations?: StagingTip[];
  diagnostic_items?: DiagnosticItem[];
  scim?: { enabled?: boolean; token_present?: boolean };
  ldap_extension?: boolean;
  licensing_note?: string;
  [key: string]: unknown;
};

type Check = {
  id: string;
  title: string;
  state: string;
  detail: string;
  tone: StatusTone;
  action?: { label: string; href: string };
};

const TONE_RANK: Record<StatusTone, number> = {
  ok: 0,
  info: 1,
  warn: 2,
  fail: 3,
};

const TONE_LABEL: Record<StatusTone, string> = {
  ok: 'Healthy',
  info: 'Info',
  warn: 'Warning',
  fail: 'Critical',
};

const TONE_BADGE: Record<StatusTone, BadgeTone> = {
  ok: 'success',
  info: 'info',
  warn: 'warning',
  fail: 'danger',
};

function worstTone(tones: StatusTone[]): StatusTone {
  return tones.reduce<StatusTone>((worst, tone) => (TONE_RANK[tone] > TONE_RANK[worst] ? tone : worst), 'ok');
}

function stagingTone(severity: string | undefined): StatusTone {
  if (severity === 'warning' || severity === 'warn') return 'warn';
  if (severity === 'error' || severity === 'danger' || severity === 'fail') return 'fail';
  if (severity === 'success' || severity === 'ok') return 'ok';
  return 'info';
}

function diagnosticTone(severity: string | undefined): StatusTone {
  if (severity === 'critical') return 'fail';
  if (severity === 'warning') return 'warn';
  return 'info';
}

function buildChecks(data: DiagnosticsData, diagnosticItems: DiagnosticItem[]): Check[] {
  const itemByCode = new Map<string, DiagnosticItem>();
  for (const item of diagnosticItems) {
    if (item.code && !itemByCode.has(item.code)) {
      itemByCode.set(item.code, item);
    }
  }
  const firstPolicyItem = diagnosticItems.find((item) => item.policy_id);
  const firstStagingItem = diagnosticItems.find((item) => item.id.startsWith('staging_'));

  const linkFor = (code: string, fallback?: DiagnosticItem): Check['action'] => {
    const item = itemByCode.get(code) ?? fallback;
    if (!item?.href) return undefined;
    return {
      href: item.href,
      label: item.remediate_label ?? __('How to fix', 'ncdlabs-site-access-policies'),
    };
  };

  const recovery = data.recovery ?? {};
  const analysis = data.policy_analysis ?? {};
  const errors = analysis.errors ?? [];
  const warnings = analysis.warnings ?? [];
  const tips = data.staging_recommendations ?? [];
  const tipTones = tips.map((tip) => stagingTone(tip.severity));
  const stagingWorst = tipTones.length === 0 ? 'ok' : worstTone(tipTones);
  const stagingDetail =
    tips.length === 0
      ? 'No staging checks reported.'
      : tips
          .filter((tip) => tip.id !== 'ok')
          .map((tip) => tip.message)
          .filter(Boolean)
          .slice(0, 2)
          .join(' ') || (tips[0]?.message ?? 'Staging environment looks fine.');

  return [
    {
      id: 'https',
      title: __('HTTPS', 'ncdlabs-site-access-policies'),
      state: data.https ? 'Secure' : 'Not SSL',
      detail: data.https
        ? 'Site is served over HTTPS.'
        : 'Passkeys and secure cookies need HTTPS in production.',
      tone: data.https ? 'ok' : 'warn',
      action: data.https ? undefined : linkFor('https_missing'),
    },
    {
      id: 'webauthn',
      title: __('Passkeys', 'ncdlabs-site-access-policies'),
      state: data.webauthn_available ? 'Available' : 'Unavailable',
      detail: data.webauthn_available
        ? `Ceremony ${data.webauthn_ceremony ?? 'ready'}.`
        : 'WebAuthn is not available in this environment.',
      tone: data.webauthn_available ? 'ok' : 'fail',
      action: data.webauthn_available ? undefined : linkFor('webauthn_unavailable'),
    },
    {
      id: 'recovery',
      title: __('Recovery', 'ncdlabs-site-access-policies'),
      state: recovery.ready ? 'Ready' : 'Missing',
      detail: recovery.ready
        ? `${recovery.recovery_codes ?? 0} recovery code(s); break-glass ${recovery.break_glass_enabled ? 'enabled' : recovery.break_glass_configured ? 'configured' : 'not set'}.`
        : 'Add recovery codes or break-glass before passkey-only policies.',
      tone: recovery.ready ? 'ok' : 'warn',
      action: recovery.ready ? undefined : linkFor('recovery_missing'),
    },
    {
      id: 'policies',
      title: __('Policies', 'ncdlabs-site-access-policies'),
      state:
        errors.length > 0
          ? `${errors.length} error${errors.length === 1 ? '' : 's'}`
          : warnings.length > 0
            ? `${warnings.length} warning${warnings.length === 1 ? '' : 's'}`
            : 'Consistent',
      detail:
        errors.length > 0
          ? 'Fix invalid scopes, authz trees, or redirects before relying on enforcement.'
          : warnings.length > 0
            ? 'Review shadowed scopes, missing auth, or password assignments.'
            : 'No policy consistency errors or warnings.',
      tone: errors.length > 0 ? 'fail' : warnings.length > 0 ? 'warn' : 'ok',
      action:
        errors.length > 0 || warnings.length > 0
          ? firstPolicyItem?.href
            ? {
                href: firstPolicyItem.href,
                label: firstPolicyItem.remediate_label ?? __('How to fix', 'ncdlabs-site-access-policies'),
              }
            : undefined
          : undefined,
    },
    {
      id: 'cache',
      title: __('Object Cache', 'ncdlabs-site-access-policies'),
      state: data.object_cache ? 'External' : 'Default',
      detail: data.object_cache
        ? 'Persistent object cache is active.'
        : 'No external object cache detected — that is fine for most sites.',
      tone: data.object_cache ? 'ok' : 'info',
    },
    {
      id: 'staging',
      title: __('Staging', 'ncdlabs-site-access-policies'),
      state: TONE_LABEL[stagingWorst],
      detail: stagingDetail,
      tone: stagingWorst,
      action:
        stagingWorst === 'warn' || stagingWorst === 'fail'
          ? firstStagingItem?.href
            ? {
                href: firstStagingItem.href,
                label: firstStagingItem.remediate_label ?? __('How to fix', 'ncdlabs-site-access-policies'),
              }
            : undefined
          : undefined,
    },
    {
      id: 'runtime',
      title: __('Runtime', 'ncdlabs-site-access-policies'),
      state: `WP ${data.wordpress_version ?? '—'} · PHP ${data.php_version ?? '—'}`,
      detail: `Plugin ${data.plugin_version ?? '—'} · edition ${data.edition ?? '—'}${data.ldap_extension ? ' · LDAP available' : ''}.`,
      tone: 'info',
    },
    {
      id: 'enterprise',
      title: __('Enterprise Hooks', 'ncdlabs-site-access-policies'),
      state: data.scim?.enabled ? 'SCIM on' : 'SCIM off',
      detail: data.scim?.enabled
        ? data.scim.token_present
          ? 'SCIM token is configured.'
          : 'SCIM is enabled but no token hash is stored.'
        : 'Identity provider and SCIM summaries are in technical details.',
      tone: data.scim?.enabled && !data.scim.token_present ? 'warn' : 'info',
      action: data.scim?.enabled && !data.scim.token_present ? linkFor('scim_token_missing') : undefined,
    },
  ];
}

function StatusLight({
  tone,
  pulse = false,
  label,
}: {
  tone: StatusTone;
  pulse?: boolean;
  label?: string;
}) {
  return (
    <span
      className={`wpapm-status-light wpapm-status-light--${tone}${pulse ? ' wpapm-status-light--pulse' : ''}`}
      role="img"
      aria-label={label ?? TONE_LABEL[tone]}
    />
  );
}

function pepperForTone(tone: StatusTone): { pose: PepperPose; caption: string } {
  if (tone === 'fail') {
    return { pose: 'defending', caption: 'Something needs attention before this site is fully protected.' };
  }
  if (tone === 'warn') {
    return { pose: 'concerned', caption: 'A few warnings showed up — worth a look, but nothing is on fire.' };
  }
  if (tone === 'info') {
    return { pose: 'inspect', caption: 'Diagnostics look calm. Expand technical details if you need the full details.' };
  }
  return { pose: 'success', caption: 'All lights look good. PePper is standing by.' };
}

export function DiagnosticsPage() {
  const navigate = useNavigate();
  const [data, setData] = useState<DiagnosticsData | null>(null);
  const [error, setError] = useState('');
  const [liveTracing, setLiveTracing] = useState(false);
  const [recentTraces, setRecentTraces] = useState<
    Array<{ id: string; outcome: string | null; reason_code: string | null }>
  >([]);
  const [explanation, setExplanation] = useState('');
  const [traceBusy, setTraceBusy] = useState(false);

  useEffect(() => {
    api<DiagnosticsData>('/diagnostics')
      .then(setData)
      .catch((e: Error) => setError(e.message));
    api<{ live_tracing: boolean; recent: Array<{ id: string; outcome: string | null; reason_code: string | null }> }>(
      '/trace'
    )
      .then((res) => {
        setLiveTracing(Boolean(res.live_tracing));
        setRecentTraces(res.recent ?? []);
      })
      .catch((e: Error) => {
        setError((prev) => prev || e.message || 'Could not load evaluation traces.');
      });
  }, []);

  const diagnosticItems = useMemo(() => data?.diagnostic_items ?? [], [data?.diagnostic_items]);
  const checks = useMemo(() => (data ? buildChecks(data, diagnosticItems) : []), [data, diagnosticItems]);
  const overall = useMemo(
    () => worstTone(checks.filter((check) => check.tone !== 'info').map((check) => check.tone)),
    [checks],
  );
  const counts = useMemo(() => {
    const next = { ok: 0, warn: 0, fail: 0, info: 0 };
    for (const check of checks) next[check.tone] += 1;
    return next;
  }, [checks]);

  const issues = useMemo(
    () =>
      diagnosticItems.map((item) => ({
        id: item.id,
        tone: diagnosticTone(item.severity),
        message: item.message ?? item.title ?? 'Diagnostic finding',
        meta: item.meta ?? (item.policy_id ? `Policy #${item.policy_id}` : item.code),
        href: item.href,
        remediate_label: item.remediate_label ?? 'How to fix',
      })),
    [diagnosticItems],
  );

  if (error) {
    return (
      <>
        <PageHeader title={__('Diagnostics', 'ncdlabs-site-access-policies')} description={__('Site health and policy consistency checks.', 'ncdlabs-site-access-policies')} />
        <Alert variant="danger" title={__('Could not load diagnostics', 'ncdlabs-site-access-policies')} role="alert">
          {error}
        </Alert>
      </>
    );
  }

  if (!data) {
    return (
      <>
        <PageHeader title={__('Diagnostics', 'ncdlabs-site-access-policies')} description={__('Site health and policy consistency checks.', 'ncdlabs-site-access-policies')} />
        <TableSkeleton rows={5} />
      </>
    );
  }

  const pepper = pepperForTone(overall);

  return (
    <>
      <PageHeader
        title={__('Diagnostics', 'ncdlabs-site-access-policies')}
        description={__('Live health lights for HTTPS, Pro passkeys, recovery, and policy consistency.', 'ncdlabs-site-access-policies')}
        status={<Badge tone={TONE_BADGE[overall]}>{TONE_LABEL[overall]}</Badge>}
      />

      <div className="wpapm-panel wpapm-monitor-summary" role="status" aria-live="polite">
        <StatusLight tone={overall} pulse={overall === 'fail' || overall === 'warn'} label={`Overall ${TONE_LABEL[overall]}`} />
        <div>
          <h2 className="wpapm-section-title" style={{ margin: 0 }}>
            System Status: {TONE_LABEL[overall]}
          </h2>
          <p className="wpapm-section-lead" style={{ marginBottom: 0 }}>
            {__('Monitoring snapshot from this WordPress site.', 'ncdlabs-site-access-policies')}
          </p>
          <div className="wpapm-monitor-summary__counts" style={{ marginTop: 12 }}>
            {counts.fail > 0 ? <Badge tone="danger">{counts.fail} critical</Badge> : null}
            {counts.warn > 0 ? <Badge tone="warning">{counts.warn} warning</Badge> : null}
            {counts.ok > 0 ? <Badge tone="success">{counts.ok} healthy</Badge> : null}
            {counts.info > 0 ? <Badge tone="info">{counts.info} info</Badge> : null}
          </div>
        </div>
      </div>

      <div className="wpapm-grid" aria-label={__('Diagnostic checks', 'ncdlabs-site-access-policies')}>
        {checks.map((check) => (
          <div key={check.id} className={`wpapm-card wpapm-status-card wpapm-status-card--${check.tone}`}>
            <div className="wpapm-status-card__header">
              <h3 className="wpapm-status-card__title">{check.title}</h3>
              <StatusLight tone={check.tone} label={`${check.title}: ${TONE_LABEL[check.tone]}`} />
            </div>
            <p className="wpapm-status-card__state">{check.state}</p>
            <p className="wpapm-status-card__detail">{check.detail}</p>
            {check.action && (check.tone === 'warn' || check.tone === 'fail') ? (
              <div className="wpapm-status-card__action">
                <Button variant="link" size="compact" onClick={() => { const path = safeInternalPath(check.action!.href); if (path) navigate(path); }}>
                  {check.action.label}
                </Button>
              </div>
            ) : null}
          </div>
        ))}
      </div>

      {issues.length > 0 ? (
        <div className="wpapm-panel">
          <h2 className="wpapm-section-title">{__('Attention Items', 'ncdlabs-site-access-policies')}</h2>
          <p className="wpapm-section-lead">{__('Policy and staging findings that need a closer look.', 'ncdlabs-site-access-policies')}</p>
          <ul className="wpapm-issue-list">
            {issues.map((issue) => (
              <li key={issue.id} className="wpapm-issue-list__item">
                <StatusLight tone={issue.tone} label={TONE_LABEL[issue.tone]} />
                <div className="wpapm-status-row__body">
                  <p className="wpapm-status-row__label">{issue.message}</p>
                  {issue.meta ? <p className="wpapm-status-row__detail">{issue.meta}</p> : null}
                  {issue.href ? (
                    <Button variant="link" size="compact" onClick={() => { const path = safeInternalPath(issue.href); if (path) navigate(path); }}>
                      {issue.remediate_label}
                    </Button>
                  ) : null}
                </div>
              </li>
            ))}
          </ul>
        </div>
      ) : (
        <div className="wpapm-panel">
          <h2 className="wpapm-section-title">{__('Attention Items', 'ncdlabs-site-access-policies')}</h2>
          <p className="wpapm-section-lead">{__('No policy errors, warnings, or staging alerts.', 'ncdlabs-site-access-policies')}</p>
        </div>
      )}

      <div className="wpapm-panel" aria-label={__('Evaluation Trace', 'ncdlabs-site-access-policies')}>
        <h2 className="wpapm-section-title">{__('Evaluation Trace', 'ncdlabs-site-access-policies')}</h2>
        <p className="wpapm-section-lead">
          {__('Temporary live tracing for Support Mode. Disabled by default for performance. Full UI arrives later.', 'ncdlabs-site-access-policies')}
        </p>
        <div className="wpapm-actions">
          <Button
            variant={liveTracing ? 'danger-secondary' : 'secondary'}
            loading={traceBusy}
            onClick={() => {
              setTraceBusy(true);
              api<{ live_tracing: boolean }>('/trace/live', {
                method: 'POST',
                body: JSON.stringify({ enabled: !liveTracing }),
              })
                .then((res) => setLiveTracing(Boolean(res.live_tracing)))
                .catch((e: Error) => setExplanation(e.message || 'Could not update live tracing.'))
                .finally(() => setTraceBusy(false));
            }}
          >
            {liveTracing ? 'Disable live tracing' : 'Enable live tracing'}
          </Button>
        </div>
        {recentTraces.length > 0 ? (
          <ul className="wpapm-issue-list" style={{ marginTop: 12 }}>
            {recentTraces.slice(0, 5).map((row) => (
              <li key={row.id} className="wpapm-issue-list__item">
                <div className="wpapm-status-row__body">
                  <p className="wpapm-status-row__label">
                    <code>{row.id}</code> · {row.outcome ?? 'unknown'}
                  </p>
                  <p className="wpapm-status-row__detail">{row.reason_code}</p>
                  <Button
                    variant="link"
                    size="compact"
                    onClick={() => {
                      setTraceBusy(true);
                      api<{ explanation: string; pepper?: { pose: string; caption: string } }>(
                        `/trace/${encodeURIComponent(row.id)}/explain`
                      )
                        .then((res) => setExplanation(res.explanation))
                        .catch((e: Error) => setExplanation(e.message || 'Could not explain this trace.'))
                        .finally(() => setTraceBusy(false));
                    }}
                  >
                    {__('Explain', 'ncdlabs-site-access-policies')}
                  </Button>
                </div>
              </li>
            ))}
          </ul>
        ) : (
          <p className="wpapm-field-hint">{__('No recent traces. Run the Policy Simulator or enable live tracing.', 'ncdlabs-site-access-policies')}</p>
        )}
        {explanation ? (
          <Alert variant="info" title={__('Explain decision', 'ncdlabs-site-access-policies')}>
            {explanation}
          </Alert>
        ) : null}
        <PepperGuide
          compact
          size="medium"
          context={{
            page: 'diagnostics',
            action: explanation ? 'explain' : '',
            liveTracing,
            diagnosticsTone: overall,
          }}
        />
      </div>

      <div className="wpapm-monitor-footer">
        <div className="wpapm-monitor-footer__mascot">
          <PepperMascot pose={pepper.pose} size="large" caption={pepper.caption} align="start" />
        </div>
        <details className="wpapm-monitor-footer__details">
          <summary>{__('Technical details (raw diagnostics)', 'ncdlabs-site-access-policies')}</summary>
          {data.licensing_note ? <p className="wpapm-field-hint">{data.licensing_note}</p> : null}
          <pre className="wpapm-code-block">{JSON.stringify(data, null, 2)}</pre>
        </details>
      </div>
    </>
  );
}
