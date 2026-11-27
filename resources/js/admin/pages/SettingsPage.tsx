import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { api } from '../lib/api';
import { PageHeader } from '../components/layout/PageHeader';
import { Button } from '../components/ui/Button';
import { StatusBadge } from '../components/ui/StatusBadge';
import { Dialog } from '../components/overlays/Dialog';
import { useTheme, type ThemeMode } from '../components/providers/ThemeProvider';
import { hasAnyFeature, hasFeature } from '../lib/features';
import { EditionBadge } from '../components/ui/EditionBadge';
import { setPepperGuidanceEnabled } from '../lib/pepper/preferences';
import { NoticeAlert, type Notice } from './shared/notice';
import { FieldError } from '../components/ui/FieldError';
import {
  AUDIT_RETENTION_MIN_DAYS,
  fieldClassName,
  hasFieldErrors,
  minNumberError,
  type FieldErrors,
} from '../lib/formValidation';
import { __, _n, sprintf } from '../lib/i18n';

type NcdLabsAdminMenuConfig = {
  enabled: boolean;
  folder_exists?: boolean;
  nested?: boolean;
  parent_slug?: string;
};

type SettingsPayload = {
  global_observe: boolean;
  setup_mode?: string;
  anonymize_ip?: boolean;
  audit_retention_days?: number;
  uninstall_mode?: string;
  policy_ui?: string;
  pepper_guidance?: boolean;
  ncdlabs_admin_menu?: boolean | NcdLabsAdminMenuConfig;
};

type RecoveryRecord = {
  id: number;
  recovery_type?: string;
  status?: string;
  created_at?: string;
  used_at?: string | null;
};

type RecoverySecretDialog = {
  title: string;
  body: string;
  secrets: string[];
};

type RecoveryReadiness = {
  recovery_codes?: number;
  break_glass_configured?: boolean;
  break_glass_enabled?: boolean;
  ready?: boolean;
};

function recoveryReadinessSummary(readiness: RecoveryReadiness | null): string {
  if (!readiness) {
    return __('Checking recovery options…', 'ncdlabs-site-access-policies');
  }
  const codes = Number(readiness.recovery_codes ?? 0);
  const codeLabel = sprintf(_n('%d recovery code', '%d recovery codes', codes, 'ncdlabs-site-access-policies'), codes);
  const breakGlass = readiness.break_glass_enabled
    ? __('break-glass enabled', 'ncdlabs-site-access-policies')
    : readiness.break_glass_configured
      ? __('break-glass configured', 'ncdlabs-site-access-policies')
      : __('no break-glass token', 'ncdlabs-site-access-policies');
  if (readiness.ready) {
    return sprintf(__('Recovery is ready — %1$s; %2$s.', 'ncdlabs-site-access-policies'), codeLabel, breakGlass);
  }
  return sprintf(
    __('Recovery is not ready yet — add recovery codes or a break-glass token before using passkey-only policies. Currently: %1$s; %2$s.', 'ncdlabs-site-access-policies'),
    codeLabel,
    breakGlass
  );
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
  const [ncdlabsAdminMenu, setNcdlabsAdminMenu] = useState(false);
  const [ncdlabsFolderExists, setNcdlabsFolderExists] = useState(false);
  const [ncdlabsFolderBaseline, setNcdlabsFolderBaseline] = useState(false);
  const [setupMode, setSetupMode] = useState('');
  const enterpriseUnlocked = hasAnyFeature('identity_providers', 'scim', 'compliance', 'siem');
  const cloudUnlocked = hasFeature('cloud_client');
  const [license, setLicense] = useState<Record<string, unknown> | null>(null);
  const [enterprise, setEnterprise] = useState<unknown>(null);
  const [cloud, setCloud] = useState<unknown>(null);
  const [recovery, setRecovery] = useState<RecoveryRecord[]>([]);
  const [recoveryReadiness, setRecoveryReadiness] = useState<RecoveryReadiness | null>(null);
  const [secretDialog, setSecretDialog] = useState<RecoverySecretDialog | null>(null);
  const [recoveryBusy, setRecoveryBusy] = useState<'codes' | 'break_glass' | null>(null);
  const [notice, setNotice] = useState<Notice | null>(null);
  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({});
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    api<SettingsPayload>('/settings').then((s) => {
      setObserve(s.global_observe);
      setSetupMode(s.setup_mode || '');
      setAnonymizeIp(Boolean(s.anonymize_ip));
      setAuditRetentionDays(s.audit_retention_days || 30);
      setUninstallMode(s.uninstall_mode || 'preserve');
      setPolicyUi(s.policy_ui === 'advanced' ? 'advanced' : 'simple');
      const enabled = s.pepper_guidance !== false;
      setPepperGuidance(enabled);
      setPepperGuidanceEnabled(enabled);
      const folder = s.ncdlabs_admin_menu;
      if (folder && typeof folder === 'object') {
        const folderEnabled = Boolean(folder.enabled);
        setNcdlabsAdminMenu(folderEnabled);
        setNcdlabsFolderBaseline(folderEnabled);
        setNcdlabsFolderExists(Boolean(folder.folder_exists));
      } else {
        const folderEnabled = Boolean(folder);
        setNcdlabsAdminMenu(folderEnabled);
        setNcdlabsFolderBaseline(folderEnabled);
        setNcdlabsFolderExists(false);
      }
    }).catch((e: Error) => setNotice({ message: e.message, variant: 'danger' }));
    api<{ items: RecoveryRecord[]; readiness: RecoveryReadiness }>('/recovery').then((result) => {
      setRecovery(result.items);
      setRecoveryReadiness(result.readiness);
    }).catch((e: Error) => setNotice({ message: e.message, variant: 'danger' }));
    api<Record<string, unknown>>('/license')
      .then(setLicense)
      .catch((e: Error) => setNotice({ message: e.message, variant: 'danger' }));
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
    const result = await api<{ items: RecoveryRecord[]; readiness: RecoveryReadiness }>('/recovery');
    setRecovery(result.items);
    setRecoveryReadiness(result.readiness);
  };

  useEffect(() => {
    if (window.location.hash !== '#recovery') {
      return;
    }
    document.getElementById('wpapm-recovery')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }, [recoveryReadiness]);

  const generateRecoveryCodes = async () => {
    setRecoveryBusy('codes');
    setNotice(null);
    try {
      const result = await api<{ codes: string[] }>('/recovery/codes', { method: 'POST', body: '{}' });
      await loadRecovery();
      setSecretDialog({
        title: __('Save your recovery codes', 'ncdlabs-site-access-policies'),
        body: __('Copy these codes now. They are shown once and cannot be retrieved later.', 'ncdlabs-site-access-policies'),
        secrets: result.codes,
      });
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    } finally {
      setRecoveryBusy(null);
    }
  };

  const createBreakGlass = async () => {
    setRecoveryBusy('break_glass');
    setNotice(null);
    try {
      const result = await api<{ token: string; guidance?: string }>('/recovery/break-glass', { method: 'POST', body: '{}' });
      await loadRecovery();
      setSecretDialog({
        title: __('Save your break-glass token', 'ncdlabs-site-access-policies'),
        body: result.guidance ?? __('Store this token offline. Enable it only for emergency recovery.', 'ncdlabs-site-access-policies'),
        secrets: [result.token],
      });
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    } finally {
      setRecoveryBusy(null);
    }
  };

  const recoveryTypeLabel = (type: string): string => {
    if (type === 'recovery_code') {
      return __('Recovery code', 'ncdlabs-site-access-policies');
    }
    if (type === 'break_glass') {
      return __('Break-glass', 'ncdlabs-site-access-policies');
    }
    return type;
  };

  const saveSettings = async () => {
    const retentionErr = minNumberError(
      auditRetentionDays,
      AUDIT_RETENTION_MIN_DAYS,
      __('Audit retention must be at least 1 day.', 'ncdlabs-site-access-policies')
    );
    const next: FieldErrors = retentionErr ? { audit_retention_days: retentionErr } : {};
    setFieldErrors(next);
    if (hasFieldErrors(next)) {
      return;
    }
    try {
      const saved = await api<SettingsPayload>('/settings', {
        method: 'POST',
        body: JSON.stringify({
          global_observe: observe,
          anonymize_ip: anonymizeIp,
          audit_retention_days: auditRetentionDays,
          uninstall_mode: uninstallMode,
          policy_ui: policyUi,
          pepper_guidance: pepperGuidance,
          ncdlabs_admin_menu: { enabled: ncdlabsAdminMenu },
          onboarding: false,
        }),
      });
      setPepperGuidanceEnabled(pepperGuidance);
      const folder = saved.ncdlabs_admin_menu;
      const nextEnabled =
        folder && typeof folder === 'object' ? Boolean(folder.enabled) : Boolean(folder);
      if (folder && typeof folder === 'object') {
        setNcdlabsFolderExists(Boolean(folder.folder_exists));
      }
      // WordPress builds the left menu on each full page load — reload so the
      // ncdLabs folder appears (or disappears) immediately.
      if (nextEnabled !== ncdlabsFolderBaseline) {
        const base = (window.wpapmAdmin?.adminUrl || '').replace(/\/?$/, '/');
        window.location.assign(`${base}admin.php?page=wpapm#/settings`);
        return;
      }
      setNcdlabsAdminMenu(nextEnabled);
      setNcdlabsFolderBaseline(nextEnabled);
      setNotice({ message: __('Settings saved.', 'ncdlabs-site-access-policies'), variant: 'success' });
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
      <PageHeader title={__('Settings', 'ncdlabs-site-access-policies')} description={__('Global behavior, recovery, and licensing.', 'ncdlabs-site-access-policies')} />
      <div className="wpapm-panel">
        <div className="wpapm-field">
          <label htmlFor="wpapm-admin-theme">{__('Theme', 'ncdlabs-site-access-policies')}</label>
          <select id="wpapm-admin-theme" value={theme} onChange={(e) => setTheme(e.target.value as ThemeMode)}>
            <option value="system">{__('System', 'ncdlabs-site-access-policies')}</option>
            <option value="light">{__('Light', 'ncdlabs-site-access-policies')}</option>
            <option value="dark">{__('Dark', 'ncdlabs-site-access-policies')}</option>
          </select>
        </div>
        <label className="wpapm-checkbox">
          <input type="checkbox" checked={observe} onChange={(e) => setObserve(e.target.checked)} />
          {__('Global observe mode', 'ncdlabs-site-access-policies')}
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
          {__('Show PePper contextual guidance', 'ncdlabs-site-access-policies')}
        </label>
        <label className="wpapm-checkbox">
          <input type="checkbox" checked={anonymizeIp} onChange={(e) => setAnonymizeIp(e.target.checked)} />
          {__('Anonymize IP addresses in audit records', 'ncdlabs-site-access-policies')}
        </label>
        <div className={fieldClassName(fieldErrors.audit_retention_days)}>
          <label htmlFor="wpapm-audit-retention">{__('Audit retention (days)', 'ncdlabs-site-access-policies')}</label>
          <input
            id="wpapm-audit-retention"
            type="number"
            min={AUDIT_RETENTION_MIN_DAYS}
            value={auditRetentionDays}
            onChange={(e) => {
              setAuditRetentionDays(Number(e.target.value));
              setFieldErrors((prev) => ({ ...prev, audit_retention_days: '' }));
            }}
            aria-invalid={Boolean(fieldErrors.audit_retention_days)}
            aria-describedby={fieldErrors.audit_retention_days ? 'wpapm-audit-retention-error' : undefined}
          />
          <FieldError id="wpapm-audit-retention-error">{fieldErrors.audit_retention_days}</FieldError>
        </div>
        <div className="wpapm-field">
          <label htmlFor="wpapm-uninstall-mode">{__('Uninstall mode', 'ncdlabs-site-access-policies')}</label>
          <select id="wpapm-uninstall-mode" value={uninstallMode} onChange={(e) => setUninstallMode(e.target.value)}>
            <option value="preserve">{__('Preserve plugin data', 'ncdlabs-site-access-policies')}</option><option value="complete">{__('Delete plugin data', 'ncdlabs-site-access-policies')}</option>
          </select>
        </div>
        <div className="wpapm-field">
          <label htmlFor="wpapm-policy-ui">{__('Policy editor mode', 'ncdlabs-site-access-policies')}</label>
          <select id="wpapm-policy-ui" value={policyUi} onChange={(e) => setPolicyUi(e.target.value)}>
            <option value="simple">{__('Simple', 'ncdlabs-site-access-policies')}</option>
            <option value="advanced">{__('Advanced', 'ncdlabs-site-access-policies')}</option>
          </select>
          <p className="wpapm-field-hint">
            Advanced unlocks nested Who conditions (AND, OR, NOT). Either way, policies are still checked in order and the first match wins.
          </p>
        </div>
        <label className="wpapm-checkbox">
          <input
            type="checkbox"
            checked={ncdlabsAdminMenu}
            onChange={(e) => setNcdlabsAdminMenu(e.target.checked)}
          />
          {__('Create an ncdLabs folder in the WordPress admin menu', 'ncdlabs-site-access-policies')}
        </label>
        <p className="wpapm-field-hint">
          {__(
            'Groups this plugin (and other ncdLabs plugins) under a shared ncdLabs menu. If another ncdLabs plugin already created the folder, this plugin nests there automatically. Saving reloads the admin screen so the menu updates right away.',
            'ncdlabs-site-access-policies'
          )}
        </p>
        {ncdlabsFolderExists ? (
          <p className="wpapm-field-hint">
            {__(
              'Another ncdLabs plugin already created this folder on this site.',
              'ncdlabs-site-access-policies'
            )}
          </p>
        ) : null}
        <Button onClick={() => void saveSettings()}>{__('Save settings', 'ncdlabs-site-access-policies')}</Button>
      </div>
      <div className="wpapm-panel">
        <h3 className="wpapm-section-title">{__('Setup Wizard', 'ncdlabs-site-access-policies')}</h3>
        <p className="wpapm-field-hint">
          {setupMode
            ? <>{sprintf(__('Last setup recipe: %s.', 'ncdlabs-site-access-policies'), setupMode)}</>
            : __('No setup recipe has been applied yet.', 'ncdlabs-site-access-policies')}{' '}
          {__('Re-running starts the wizard again and will not delete existing policies. When you finish, it creates or updates the setup-generated policy.', 'ncdlabs-site-access-policies')}
        </p>
        <Button
          variant="secondary"
          loading={busy}
          data-wpapm-tour="setup-rerun"
          onClick={() => void rerunSetup()}
        >
          {__('Re-run setup wizard', 'ncdlabs-site-access-policies')}
        </Button>
      </div>
      <div className="wpapm-panel" id="wpapm-recovery">
        <h3 className="wpapm-section-title">{__('Recovery', 'ncdlabs-site-access-policies')}</h3>
        <p className="wpapm-section-lead">{recoveryReadinessSummary(recoveryReadiness)}</p>
        <div className="wpapm-actions">
          <Button
            variant="secondary"
            loading={recoveryBusy === 'codes'}
            onClick={() => void generateRecoveryCodes()}
          >
            {__('Generate recovery codes', 'ncdlabs-site-access-policies')}
          </Button>
          <Button
            variant="secondary"
            loading={recoveryBusy === 'break_glass'}
            onClick={() => void createBreakGlass()}
          >
            {__('Create break-glass token', 'ncdlabs-site-access-policies')}
          </Button>
        </div>
        <table className="wpapm-table wpapm-table--responsive">
          <thead><tr><th>{__('ID', 'ncdlabs-site-access-policies')}</th><th>{__('Type', 'ncdlabs-site-access-policies')}</th><th>{__('Status', 'ncdlabs-site-access-policies')}</th><th>{__('Created', 'ncdlabs-site-access-policies')}</th><th></th></tr></thead>
          <tbody>
            {recovery.length === 0 ? <tr><td colSpan={5}>{__('No recovery records.', 'ncdlabs-site-access-policies')}</td></tr> : recovery.map((item) => {
              const status = String(item.status ?? 'enabled');
              const recoveryType = String(item.recovery_type ?? '');
              const isBreakGlass = recoveryType === 'break_glass';
              const canToggle = isBreakGlass && (status === 'enabled' || status === 'disabled');
              const nextStatus = status === 'enabled' ? 'disabled' : 'enabled';
              return (
                <tr key={String(item.id)}>
                  <td data-label={__('ID', 'ncdlabs-site-access-policies')}>{String(item.id)}</td>
                  <td data-label={__('Type', 'ncdlabs-site-access-policies')}>{recoveryTypeLabel(recoveryType)}</td>
                  <td data-label={__('Status', 'ncdlabs-site-access-policies')}><StatusBadge status={status} /></td>
                  <td data-label={__('Created', 'ncdlabs-site-access-policies')}>{String(item.created_at ?? '—')}</td>
                  <td data-label={__('Actions', 'ncdlabs-site-access-policies')}>
                    {canToggle ? (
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
                        {nextStatus === 'enabled'
                          ? __('Enable', 'ncdlabs-site-access-policies')
                          : __('Disable', 'ncdlabs-site-access-policies')}
                      </Button>
                    ) : null}
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
      <div className="wpapm-panel">
        <h3 className="wpapm-section-title">{__('License', 'ncdlabs-site-access-policies')}</h3>
        {license ? (
          <>
            <table className="wpapm-table">
              <tbody>
                <tr>
                  <th scope="row">{__('Edition', 'ncdlabs-site-access-policies')}</th>
                  <td>{String(license.edition ?? 'free')}</td>
                </tr>
                <tr>
                  <th scope="row">{__('SKU', 'ncdlabs-site-access-policies')}</th>
                  <td>{license.sku ? String(license.sku) : __('Not configured', 'ncdlabs-site-access-policies')}</td>
                </tr>
                <tr>
                  <th scope="row">{__('Entitlement', 'ncdlabs-site-access-policies')}</th>
                  <td>
                    {license.verification_state === 'explicit_config'
                      ? __('Configured in wp-config.php', 'ncdlabs-site-access-policies')
                      : license.verification_state === 'development_override'
                        ? __('Local development override', 'ncdlabs-site-access-policies')
                        : __('Not configured — paid features disabled', 'ncdlabs-site-access-policies')}
                  </td>
                </tr>
                <tr>
                  <th scope="row">{__('Remote license checks', 'ncdlabs-site-access-policies')}</th>
                  <td>{__('None — entitlement is explicit wp-config only', 'ncdlabs-site-access-policies')}</td>
                </tr>
              </tbody>
            </table>
            {typeof license.setup_hint === 'string' && license.setup_hint !== '' ? (
              <p className="wpapm-field-hint">{license.setup_hint}</p>
            ) : null}
            {typeof license.entitlement_method === 'string' && license.entitlement_method !== '' ? (
              <p className="wpapm-field-hint">{license.entitlement_method}</p>
            ) : null}
            <details className="wpapm-monitor-footer__details">
              <summary>{__('Raw license status', 'ncdlabs-site-access-policies')}</summary>
              <pre className="wpapm-code-block">{JSON.stringify(license, null, 2)}</pre>
            </details>
          </>
        ) : (
          <p className="wpapm-field-hint">{__('Loading license status…', 'ncdlabs-site-access-policies')}</p>
        )}
        <p className="wpapm-field-hint">
          Paid features need the Premium companion from{' '}
          <a
            href={window.wpapmAdmin?.upgradeUrl || 'https://ncdlabs.com/ncdlabs-site-access-policies/learn-more/'}
            target="_blank"
            rel="noopener noreferrer"
          >
            ncdLabs
          </a>
          . Free does not use license keys or phone-home checks.{' '}
          <a href={window.wpapmAdmin?.wiki || 'https://git.ncdlabs.com/ncdlabs/ncdlabs-site-access-policies/wiki'} target="_blank" rel="noopener noreferrer">
            {__('Documentation', 'ncdlabs-site-access-policies')}
          </a>
        </p>
        <p className="wpapm-field-hint">
          {__(
            'Optional outbound integrations (identity providers, SIEM webhooks, cloud backups) send data only to endpoints you configure.',
            'ncdlabs-site-access-policies'
          )}{' '}
          <a
            href="https://ncdlabs.com/products/ncdlabs-site-access-policies/privacy/"
            target="_blank"
            rel="noopener noreferrer"
          >
            {__('Privacy notice', 'ncdlabs-site-access-policies')}
          </a>
        </p>
      </div>
      {enterpriseUnlocked ? (
        <div className="wpapm-panel">
          <h3 className="wpapm-section-title">{__('Enterprise IdPs', 'ncdlabs-site-access-policies')}</h3>
          <pre className="wpapm-code-block">{JSON.stringify(enterprise, null, 2)}</pre>
        </div>
      ) : (
        <div className="wpapm-panel">
          <h3 className="wpapm-section-title">{__('Enterprise', 'ncdlabs-site-access-policies')}</h3>
          <p className="wpapm-field-hint">
            {__('Identity providers, SCIM, SIEM, and compliance evidence ship in Premium.', 'ncdlabs-site-access-policies')}{' '}
            <EditionBadge edition="enterprise" />{' '}
            {__('See the Enterprise screen.', 'ncdlabs-site-access-policies')}
          </p>
        </div>
      )}
      {cloudUnlocked ? (
        <div className="wpapm-panel">
          <h3 className="wpapm-section-title">{__('Cloud', 'ncdlabs-site-access-policies')}</h3>
          <pre className="wpapm-code-block">{JSON.stringify(cloud, null, 2)}</pre>
        </div>
      ) : (
        <div className="wpapm-panel">
          <h3 className="wpapm-section-title">{__('Cloud', 'ncdlabs-site-access-policies')}</h3>
          <p className="wpapm-field-hint">
            {__('Cloud client features ship in Premium.', 'ncdlabs-site-access-policies')}{' '}
            <EditionBadge edition="agency" />
          </p>
        </div>
      )}
      <Dialog
        open={secretDialog !== null}
        title={secretDialog?.title ?? ''}
        size="sm"
        onClose={() => setSecretDialog(null)}
        footer={
          <div className="wpapm-actions wpapm-actions--dialog">
            <Button onClick={() => setSecretDialog(null)}>
              {__('I saved these', 'ncdlabs-site-access-policies')}
            </Button>
          </div>
        }
      >
        {secretDialog ? (
          <>
            <p className="wpapm-section-lead">{secretDialog.body}</p>
            <pre className="wpapm-code-block">{secretDialog.secrets.join('\n')}</pre>
          </>
        ) : null}
      </Dialog>
      <NoticeAlert notice={notice} onDismiss={() => setNotice(null)} />
    </>
  );
}
