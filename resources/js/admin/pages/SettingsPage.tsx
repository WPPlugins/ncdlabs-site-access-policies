import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { api } from '../lib/api';
import { PageHeader } from '../components/layout/PageHeader';
import { Button } from '../components/ui/Button';
import { StatusBadge } from '../components/ui/StatusBadge';
import { useTheme, type ThemeMode } from '../components/providers/ThemeProvider';
import { hasAnyFeature, hasFeature } from '../lib/features';
import { setPepperGuidanceEnabled } from '../lib/pepper/preferences';
import { NoticeAlert, type Notice } from './shared/notice';

type RecoveryReadiness = {
  recovery_codes?: number;
  break_glass_configured?: boolean;
  break_glass_enabled?: boolean;
  ready?: boolean;
};

function recoveryReadinessSummary(readiness: RecoveryReadiness | null): string {
  if (!readiness) {
    return 'Checking recovery options…';
  }
  const codes = Number(readiness.recovery_codes ?? 0);
  const codeLabel = codes === 1 ? '1 recovery code' : `${codes} recovery codes`;
  const breakGlass = readiness.break_glass_enabled
    ? 'break-glass enabled'
    : readiness.break_glass_configured
      ? 'break-glass configured'
      : 'no break-glass token';
  if (readiness.ready) {
    return `Recovery is ready — ${codeLabel}; ${breakGlass}.`;
  }
  return `Recovery is not ready yet — add recovery codes or a break-glass token before using passkey-only policies. Currently: ${codeLabel}; ${breakGlass}.`;
}

export function SettingsPage() {
  const navigate = useNavigate();
  const { theme, setTheme } = useTheme();
  const [observe, setObserve] = useState(false);
  const [anonymizeIp, setAnonymizeIp] = useState(false);
  const [auditRetentionDays, setAuditRetentionDays] = useState(30);
  const [uninstallMode, setUninstallMode] = useState('preserve');
  const [policyUi, setPolicyUi] = useState('simple');
  const [pepperGuidance, setPepperGuidance] = useState(true);
  const [setupMode, setSetupMode] = useState('');
  const enterpriseUnlocked = hasAnyFeature('identity_providers', 'scim', 'compliance', 'siem');
  const cloudUnlocked = hasFeature('cloud_client');
  const [license, setLicense] = useState<Record<string, unknown> | null>(null);
  const [enterprise, setEnterprise] = useState<unknown>(null);
  const [cloud, setCloud] = useState<unknown>(null);
  const [recovery, setRecovery] = useState<Array<Record<string, unknown>>>([]);
  const [recoveryReadiness, setRecoveryReadiness] = useState<RecoveryReadiness | null>(null);
  const [codes, setCodes] = useState<string[]>([]);
  const [notice, setNotice] = useState<Notice | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    api<{ global_observe: boolean; setup_mode?: string; anonymize_ip?: boolean; audit_retention_days?: number; uninstall_mode?: string; policy_ui?: string; pepper_guidance?: boolean }>('/settings').then((s) => {
      setObserve(s.global_observe);
      setSetupMode(s.setup_mode || '');
      setAnonymizeIp(Boolean(s.anonymize_ip));
      setAuditRetentionDays(s.audit_retention_days || 30);
      setUninstallMode(s.uninstall_mode || 'preserve');
      setPolicyUi(s.policy_ui === 'advanced' ? 'advanced' : 'simple');
      const enabled = s.pepper_guidance !== false;
      setPepperGuidance(enabled);
      setPepperGuidanceEnabled(enabled);
    });
    api<{ items: Array<Record<string, unknown>>; readiness: RecoveryReadiness }>('/recovery').then((result) => {
      setRecovery(result.items);
      setRecoveryReadiness(result.readiness);
    });
    api<Record<string, unknown>>('/license').then(setLicense);
    if (enterpriseUnlocked) {
      api('/enterprise/idp')
        .then(setEnterprise)
        .catch(() => {
          setEnterprise(null);
        });
    }
    if (cloudUnlocked) {
      api('/cloud')
        .then(setCloud)
        .catch(() => {
          setCloud(null);
        });
    }
  }, [enterpriseUnlocked, cloudUnlocked]);

  const loadRecovery = async () => {
    const result = await api<{ items: Array<Record<string, unknown>>; readiness: RecoveryReadiness }>('/recovery');
    setRecovery(result.items);
    setRecoveryReadiness(result.readiness);
  };

  const saveSettings = async () => {
    try {
      await api('/settings', {
        method: 'POST',
        body: JSON.stringify({
          global_observe: observe,
          anonymize_ip: anonymizeIp,
          audit_retention_days: auditRetentionDays,
          uninstall_mode: uninstallMode,
          policy_ui: policyUi,
          pepper_guidance: pepperGuidance,
          onboarding: false,
        }),
      });
      setPepperGuidanceEnabled(pepperGuidance);
      setNotice({ message: 'Settings saved.', variant: 'success' });
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    }
  };

  const rerunSetup = async () => {
    setBusy(true);
    setNotice(null);
    try {
      await api('/settings', { method: 'POST', body: JSON.stringify({ onboarding: true }) });
      navigate('/setup');
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <PageHeader title="Settings" description="Global behavior, recovery, and licensing." />
      <div className="wpapm-panel">
        <div className="wpapm-field">
          <label>Theme</label>
          <select value={theme} onChange={(e) => setTheme(e.target.value as ThemeMode)}>
            <option value="system">System</option>
            <option value="light">Light</option>
            <option value="dark">Dark</option>
          </select>
        </div>
        <label className="wpapm-checkbox">
          <input type="checkbox" checked={observe} onChange={(e) => setObserve(e.target.checked)} />
          Global observe mode
        </label>
        <label className="wpapm-checkbox">
          <input
            type="checkbox"
            checked={pepperGuidance}
            onChange={(e) => {
              setPepperGuidance(e.target.checked);
              setPepperGuidanceEnabled(e.target.checked);
            }}
          />
          Show PePper contextual guidance
        </label>
        <label className="wpapm-checkbox">
          <input type="checkbox" checked={anonymizeIp} onChange={(e) => setAnonymizeIp(e.target.checked)} />
          Anonymize IP addresses in audit records
        </label>
        <div className="wpapm-field"><label>Audit retention (days)</label><input type="number" min="1" value={auditRetentionDays} onChange={(e) => setAuditRetentionDays(Number(e.target.value))} /></div>
        <div className="wpapm-field">
          <label>Uninstall mode</label>
          <select value={uninstallMode} onChange={(e) => setUninstallMode(e.target.value)}>
            <option value="preserve">Preserve plugin data</option><option value="complete">Delete plugin data</option>
          </select>
        </div>
        <div className="wpapm-field">
          <label htmlFor="wpapm-policy-ui">Policy editor mode</label>
          <select id="wpapm-policy-ui" value={policyUi} onChange={(e) => setPolicyUi(e.target.value)}>
            <option value="simple">Simple</option>
            <option value="advanced">Advanced</option>
          </select>
          <p className="wpapm-field-hint">
            Advanced unlocks nested Who conditions (AND, OR, NOT). Either way, policies are still checked in order and the first match wins.
          </p>
        </div>
        <Button onClick={() => void saveSettings()}>Save settings</Button>
      </div>
      <div className="wpapm-panel">
        <h3 className="wpapm-section-title">Setup wizard</h3>
        <p className="wpapm-field-hint">
          {setupMode
            ? <>Last setup recipe: <strong>{setupMode}</strong>.</>
            : 'No setup recipe has been applied yet.'}{' '}
          Re-running starts the wizard again and will not delete existing policies. When you finish, it creates or updates the setup-generated policy.
        </p>
        <Button
          variant="secondary"
          loading={busy}
          data-wpapm-tour="setup-rerun"
          onClick={() => void rerunSetup()}
        >
          Re-run setup wizard
        </Button>
      </div>
      <div className="wpapm-panel">
        <h3 className="wpapm-section-title">Recovery</h3>
        <p className="wpapm-field-hint">{recoveryReadinessSummary(recoveryReadiness)}</p>
        <div className="wpapm-actions">
          <Button variant="secondary" onClick={() => api<{ codes: string[] }>('/recovery/codes', { method: 'POST', body: '{}' }).then((r) => setCodes(r.codes)).catch((e: Error) => setNotice({ message: e.message, variant: 'danger' }))}>Generate recovery codes</Button>
          <Button variant="secondary" onClick={() => api('/recovery/break-glass', { method: 'POST', body: '{}' }).then(() => { setNotice({ message: 'Break-glass token created. Keep a copy somewhere safe offline.', variant: 'success' }); return loadRecovery(); }).catch((e: Error) => setNotice({ message: e.message, variant: 'danger' }))}>Create break-glass</Button>
        </div>
        {codes.length > 0 && <pre className="wpapm-code-block">{codes.join('\n')}</pre>}
        <table className="wpapm-table wpapm-table--responsive">
          <thead><tr><th>ID</th><th>Type</th><th>Status</th><th>Expires</th><th></th></tr></thead>
          <tbody>
            {recovery.length === 0 ? <tr><td colSpan={5}>No recovery records.</td></tr> : recovery.map((item) => {
              const status = String(item.status ?? 'enabled');
              const nextStatus = status === 'enabled' ? 'disabled' : 'enabled';
              return (
                <tr key={String(item.id)}>
                  <td data-label="ID">{String(item.id)}</td>
                  <td data-label="Type">{String(item.type ?? item.kind ?? 'break-glass')}</td>
                  <td data-label="Status"><StatusBadge status={status} /></td>
                  <td data-label="Expires">{String(item.expires_at ?? '—')}</td>
                  <td data-label="Actions">
                    <Button
                      variant="secondary"
                      size="compact"
                      onClick={() =>
                        api(`/recovery/break-glass/${item.id}`, {
                          method: 'POST',
                          body: JSON.stringify({ status: nextStatus }),
                        })
                          .then(loadRecovery)
                          .catch((e: Error) => setNotice({ message: e.message, variant: 'danger' }))
                      }
                    >
                      {nextStatus === 'enabled' ? 'Enable' : 'Disable'}
                    </Button>
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
      <div className="wpapm-panel">
        <h3 className="wpapm-section-title">License</h3>
        <pre className="wpapm-code-block">{JSON.stringify(license, null, 2)}</pre>
        <p className="wpapm-field-hint">
          Paid features need the Premium companion from{' '}
          <a
            href={window.wpapmAdmin.upgradeUrl || 'https://ncdlabs.com/ncdlabs-site-access-policies/learn-more/'}
            target="_blank"
            rel="noopener noreferrer"
          >
            ncdLabs
          </a>
          . Free does not use license keys.{' '}
          <a href={window.wpapmAdmin.wiki} target="_blank" rel="noopener noreferrer">
            Documentation
          </a>
        </p>
      </div>
      {enterpriseUnlocked ? (
        <div className="wpapm-panel">
          <h3 className="wpapm-section-title">Enterprise IdPs</h3>
          <pre className="wpapm-code-block">{JSON.stringify(enterprise, null, 2)}</pre>
        </div>
      ) : (
        <div className="wpapm-panel">
          <h3 className="wpapm-section-title">Enterprise</h3>
          <p className="wpapm-field-hint">
            Identity providers, SCIM, SIEM, and compliance evidence ship in Premium (Enterprise). See the Enterprise
            screen.
          </p>
        </div>
      )}
      {cloudUnlocked ? (
        <div className="wpapm-panel">
          <h3 className="wpapm-section-title">Cloud</h3>
          <pre className="wpapm-code-block">{JSON.stringify(cloud, null, 2)}</pre>
        </div>
      ) : (
        <div className="wpapm-panel">
          <h3 className="wpapm-section-title">Cloud</h3>
          <p className="wpapm-field-hint">Cloud client features ship in Premium (Agency).</p>
        </div>
      )}
      <NoticeAlert notice={notice} onDismiss={() => setNotice(null)} />
    </>
  );
}
