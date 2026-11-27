import { useCallback, useEffect, useState } from 'react';
import { api } from '../lib/api';
import { PageHeader } from '../components/layout/PageHeader';
import { Alert } from '../components/feedback/Alert';
import { Button } from '../components/ui/Button';
import { PepperGuide } from '../components/Pepper';
import { RoleMultiSelect } from '../components/ui/RoleMultiSelect';
import { UserSelect } from '../components/ui/UserMultiSelect';
import { AccessGroupMultiSelect } from '../components/ui/AccessGroupMultiSelect';
import { Badge, toneFromOutcome } from '../components/ui/StatusBadge';
import { FieldError } from '../components/ui/FieldError';
import {
  fieldClassName,
  hasFieldErrors,
  jsonObjectError,
  requiredText,
  type FieldErrors,
} from '../lib/formValidation';
import { __, sprintf } from '../lib/i18n';

type TimelineStep = {
  id: string;
  label: string;
  kind: string;
  status: string;
  diagnostics?: Record<string, unknown>;
};

type SimReport = {
  outcome?: string;
  reason_code?: string;
  matched_policy?: { id: number; name: string } | null;
  observe_mode?: boolean;
  challenge?: { type?: string; strategy?: string };
  authentication?: { required?: boolean; satisfied?: boolean };
  authorization?: { allowed?: boolean };
  timeline?: TimelineStep[];
  policies_evaluated?: Array<Record<string, unknown>>;
  diagnostics?: Record<string, unknown>;
  performance?: Record<string, unknown>;
  request?: Record<string, unknown>;
  explanation?: string;
  trace_id?: string;
};

type Scenario = {
  id: string;
  name: string;
  request: Record<string, unknown>;
  last_report?: Record<string, unknown>;
};

type DiffChange = { field: string; before: unknown; after: unknown };

const emptyForm = {
  hostname: 'example.com',
  path: '/',
  method: 'GET',
  logged_in: false,
  wp_user_id: '' as string,
  email: '',
  roles: [] as string[],
  capabilities: '',
  access_group_ids: [] as number[],
  password_session: false,
  passkey_session: false,
  session_policy_id: '',
  global_observe: false,
  email_domain_ok: false,
  authorized_user: false,
  ip: '',
  authentication_method: '',
  query_json: '',
  headers_json: '',
  cookies_json: '',
};

function parseJsonObject(raw: string, label: string): Record<string, string> {
  const trimmed = raw.trim();
  if (!trimmed) return {};
  const parsed = JSON.parse(trimmed) as unknown;
  if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
    throw new Error(`${label} must be a JSON object`);
  }
  const out: Record<string, string> = {};
  for (const [k, v] of Object.entries(parsed as Record<string, unknown>)) {
    if (typeof v === 'string' || typeof v === 'number' || typeof v === 'boolean') {
      out[k] = String(v);
    }
  }
  return out;
}

function stepBadgeTone(status: string): 'success' | 'warning' | 'info' {
  if (status === 'matched' || status === 'allowed' || status === 'satisfied') return 'success';
  if (status === 'denied' || status === 'required') return 'warning';
  return 'info';
}

function timelineKindLabel(kind: string): string {
  const labels: Record<string, string> = {
    request: __('Request', 'ncdlabs-site-access-policies'),
    policy: __('Policy', 'ncdlabs-site-access-policies'),
    authentication: __('Authentication', 'ncdlabs-site-access-policies'),
    authorization: __('Authorization', 'ncdlabs-site-access-policies'),
    challenge: __('Challenge', 'ncdlabs-site-access-policies'),
    outcome: __('Outcome', 'ncdlabs-site-access-policies'),
  };
  return labels[kind] || kind;
}

export function SimulatorPage() {
  const [form, setForm] = useState(emptyForm);
  const [report, setReport] = useState<SimReport | null>(null);
  const [raw, setRaw] = useState<Record<string, unknown> | null>(null);
  const [scenarios, setScenarios] = useState<Scenario[]>([]);
  const [scenarioName, setScenarioName] = useState('');
  const [selectedScenarioId, setSelectedScenarioId] = useState('');
  const [diff, setDiff] = useState<DiffChange[] | null>(null);
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState('');
  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({});
  const [openSections, setOpenSections] = useState<Record<string, boolean>>({
    timeline: true,
    diagnostics: false,
    performance: true,
  });

  const loadScenarios = useCallback(async () => {
    const data = await api<{ scenarios: Scenario[] }>('/simulator/scenarios');
    setScenarios(data.scenarios ?? []);
  }, []);

  useEffect(() => {
    void loadScenarios().catch((e: Error) => {
      setMsg(e.message || __('Could not load saved scenarios.', 'ncdlabs-site-access-policies'));
    });
  }, [loadScenarios]);

  const validateRequest = (): FieldErrors => {
    const next: FieldErrors = {};
    const hostErr = requiredText(form.hostname, __('Enter a domain name.', 'ncdlabs-site-access-policies'));
    if (hostErr) next.hostname = hostErr;
    const path = form.path.trim();
    if (path === '') {
      next.path = __('Enter a request path.', 'ncdlabs-site-access-policies');
    } else if (!path.startsWith('/')) {
      next.path = __('Path scopes must start with /.', 'ncdlabs-site-access-policies');
    }
    const queryErr = jsonObjectError(form.query_json, __('Query parameters', 'ncdlabs-site-access-policies'));
    if (queryErr) next.query_json = queryErr;
    const headersErr = jsonObjectError(form.headers_json, __('Headers', 'ncdlabs-site-access-policies'));
    if (headersErr) next.headers_json = headersErr;
    const cookiesErr = jsonObjectError(form.cookies_json, __('Cookies', 'ncdlabs-site-access-policies'));
    if (cookiesErr) next.cookies_json = cookiesErr;
    return next;
  };

  const buildPayload = () => {
    const caps = form.capabilities
      .split(',')
      .map((c) => c.trim())
      .filter(Boolean);
    return {
      hostname: form.hostname.trim() || 'example.com',
      path: form.path.trim() || '/',
      method: form.method,
      logged_in: form.logged_in,
      wp_user_id: form.wp_user_id ? Number(form.wp_user_id) : null,
      email: form.email,
      roles: form.roles,
      capabilities: caps,
      access_group_ids: form.access_group_ids,
      password_session: form.password_session,
      passkey_session: form.passkey_session,
      session_policy_id: form.session_policy_id ? Number(form.session_policy_id) : null,
      global_observe: form.global_observe,
      email_domain_ok: form.email_domain_ok,
      authorized_user: form.authorized_user,
      ip: form.ip,
      authentication_method: form.authentication_method,
      query: parseJsonObject(form.query_json, __('Query parameters', 'ncdlabs-site-access-policies')),
      headers: parseJsonObject(form.headers_json, __('Headers', 'ncdlabs-site-access-policies')),
      cookies: parseJsonObject(form.cookies_json, __('Cookies', 'ncdlabs-site-access-policies')),
    };
  };

  const run = async () => {
    const nextErrors = validateRequest();
    setFieldErrors(nextErrors);
    if (hasFieldErrors(nextErrors)) {
      return;
    }
    setBusy(true);
    setMsg('');
    setDiff(null);
    try {
      const payload = buildPayload();
      const result = await api<Record<string, unknown>>('/simulate', {
        method: 'POST',
        body: JSON.stringify(payload),
      });
      setRaw(result);
      const next = (result.report as SimReport) ?? (result as SimReport);
      setReport(next);

      if (selectedScenarioId) {
        const prior = scenarios.find((s) => s.id === selectedScenarioId)?.last_report;
        if (prior && typeof prior === 'object') {
          const changes: DiffChange[] = [];
          const pairs: Array<[string, unknown, unknown]> = [
            ['outcome', prior.outcome, next.outcome],
            ['reason_code', prior.reason_code, next.reason_code],
            [
              'matched_policy_id',
              (prior.matched_policy as { id?: number } | null)?.id,
              next.matched_policy?.id,
            ],
            [
              'challenge_type',
              (prior.challenge as { type?: string } | undefined)?.type,
              next.challenge?.type,
            ],
            [
              'authentication_satisfied',
              (prior.authentication as { satisfied?: boolean } | undefined)?.satisfied,
              next.authentication?.satisfied,
            ],
            [
              'authorization_allowed',
              (prior.authorization as { allowed?: boolean } | undefined)?.allowed,
              next.authorization?.allowed,
            ],
          ];
          for (const [field, before, after] of pairs) {
            if (before !== after) changes.push({ field, before, after });
          }
          setDiff(changes.length ? changes : null);
        }
      }
    } catch (e) {
      setMsg(e instanceof Error ? e.message : __('Simulation failed', 'ncdlabs-site-access-policies'));
    } finally {
      setBusy(false);
    }
  };

  const saveScenario = async () => {
    const nextErrors = validateRequest();
    setFieldErrors(nextErrors);
    if (hasFieldErrors(nextErrors)) {
      return;
    }
    setBusy(true);
    try {
      const saved = await api<Scenario>('/simulator/scenarios', {
        method: 'POST',
        body: JSON.stringify({
          id: selectedScenarioId || undefined,
          name: scenarioName || __('Untitled scenario', 'ncdlabs-site-access-policies'),
          request: buildPayload(),
          last_report: report ?? undefined,
        }),
      });
      setSelectedScenarioId(saved.id);
      setScenarioName(saved.name);
      await loadScenarios();
      setMsg(__('Scenario saved', 'ncdlabs-site-access-policies'));
    } catch (e) {
      setMsg(e instanceof Error ? e.message : __('Save failed', 'ncdlabs-site-access-policies'));
    } finally {
      setBusy(false);
    }
  };

  const loadScenario = (id: string) => {
    const s = scenarios.find((row) => row.id === id);
    if (!s) return;
    setSelectedScenarioId(s.id);
    setScenarioName(s.name);
    const r = s.request ?? {};
    setForm({
      ...emptyForm,
      hostname: String(r.hostname ?? 'example.com'),
      path: String(r.path ?? '/'),
      method: String(r.method ?? 'GET'),
      logged_in: Boolean(r.logged_in),
      wp_user_id: r.wp_user_id ? String(r.wp_user_id) : '',
      email: String(r.email ?? ''),
      roles: Array.isArray(r.roles) ? r.roles.map(String) : [],
      capabilities: Array.isArray(r.capabilities) ? r.capabilities.join(', ') : '',
      access_group_ids: Array.isArray(r.access_group_ids)
        ? r.access_group_ids.map((id) => Number(id)).filter((n) => Number.isFinite(n) && n > 0)
        : [],
      password_session: Boolean(r.password_session),
      passkey_session: Boolean(r.passkey_session),
      session_policy_id: r.session_policy_id ? String(r.session_policy_id) : '',
      global_observe: Boolean(r.global_observe),
      email_domain_ok: Boolean(r.email_domain_ok),
      authorized_user: Boolean(r.authorized_user),
      ip: String(r.ip ?? ''),
      authentication_method: String(r.authentication_method ?? ''),
      query_json: r.query && typeof r.query === 'object' ? JSON.stringify(r.query, null, 2) : '',
      headers_json: r.headers && typeof r.headers === 'object' ? JSON.stringify(r.headers, null, 2) : '',
      cookies_json: r.cookies && typeof r.cookies === 'object' ? JSON.stringify(r.cookies, null, 2) : '',
    });
  };

  const deleteScenario = async () => {
    if (!selectedScenarioId) return;
    setBusy(true);
    try {
      await api(`/simulator/scenarios/${encodeURIComponent(selectedScenarioId)}`, { method: 'DELETE' });
      setSelectedScenarioId('');
      setScenarioName('');
      await loadScenarios();
      setMsg(__('Scenario deleted', 'ncdlabs-site-access-policies'));
    } catch (e) {
      setMsg(e instanceof Error ? e.message : __('Delete failed', 'ncdlabs-site-access-policies'));
    } finally {
      setBusy(false);
    }
  };

  const duplicateScenario = async () => {
    const nextErrors = validateRequest();
    setFieldErrors(nextErrors);
    if (hasFieldErrors(nextErrors)) {
      return;
    }
    setBusy(true);
    try {
      const saved = await api<Scenario>('/simulator/scenarios', {
        method: 'POST',
        body: JSON.stringify({
          name: sprintf(__('%s (copy)', 'ncdlabs-site-access-policies'), scenarioName || __('Untitled scenario', 'ncdlabs-site-access-policies')),
          request: buildPayload(),
          last_report: report ?? undefined,
        }),
      });
      setSelectedScenarioId(saved.id);
      setScenarioName(saved.name);
      await loadScenarios();
      setMsg(__('Scenario duplicated', 'ncdlabs-site-access-policies'));
    } catch (e) {
      setMsg(e instanceof Error ? e.message : __('Duplicate failed', 'ncdlabs-site-access-policies'));
    } finally {
      setBusy(false);
    }
  };

  const exportScenarios = async () => {
    try {
      const data = await api<Record<string, unknown>>('/simulator/scenarios/export');
      const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = 'wpapm-simulator-scenarios.json';
      document.body.appendChild(a);
      a.click();
      a.remove();
      window.setTimeout(() => URL.revokeObjectURL(url), 1000);
      setMsg(__('Scenarios exported', 'ncdlabs-site-access-policies'));
    } catch (e) {
      setMsg(e instanceof Error ? e.message : __('Scenario export failed', 'ncdlabs-site-access-policies'));
    }
  };

  const importScenarios = async (file: File) => {
    try {
      const text = await file.text();
      const parsed = JSON.parse(text) as { scenarios?: unknown[] };
      await api('/simulator/scenarios/import', {
        method: 'POST',
        body: JSON.stringify({ scenarios: parsed.scenarios ?? [] }),
      });
      await loadScenarios();
      setMsg(__('Scenarios imported', 'ncdlabs-site-access-policies'));
    } catch (e) {
      setMsg(e instanceof Error ? e.message : __('Scenario import failed', 'ncdlabs-site-access-policies'));
    }
  };

  const toggle = (key: string) =>
    setOpenSections((prev) => ({ ...prev, [key]: !prev[key] }));

  return (
    <>
      <PageHeader
        title={__('Policy Simulator', 'ncdlabs-site-access-policies')}
        description={__('Try sample requests through the same decision pipeline used in production — without changing sessions or cookies.', 'ncdlabs-site-access-policies')}
        primaryAction={
          <Button variant="primary" loading={busy} onClick={() => void run()}>
            {__('Run simulation', 'ncdlabs-site-access-policies')}
          </Button>
        }
        secondaryActions={
          <>
            <Button variant="secondary" disabled={busy} onClick={() => void saveScenario()}>
              {__('Save scenario', 'ncdlabs-site-access-policies')}
            </Button>
            <Button variant="tertiary" disabled={busy} onClick={() => void exportScenarios()}>
              {__('Export', 'ncdlabs-site-access-policies')}
            </Button>
          </>
        }
      />

      {msg ? (
        <Alert variant={msg.toLowerCase().includes('fail') ? 'danger' : 'success'}>{msg}</Alert>
      ) : null}

      <div className="wpapm-sim-layout">
        <section className="wpapm-panel" aria-label={__('Simulation request', 'ncdlabs-site-access-policies')}>
          <h2 className="wpapm-section-title">{__('Request', 'ncdlabs-site-access-policies')}</h2>
          <p className="wpapm-section-lead">{__('Describe the visitor context. Nothing here mutates production state.', 'ncdlabs-site-access-policies')}</p>

          <div className="wpapm-field-row">
            <label className={fieldClassName(fieldErrors.hostname)}>
              <span>{__('Domain name', 'ncdlabs-site-access-policies')}</span>
              <input
                id="wpapm-sim-hostname"
                value={form.hostname}
                onChange={(e) => {
                  setForm({ ...form, hostname: e.target.value });
                  setFieldErrors((prev) => ({ ...prev, hostname: '' }));
                }}
                aria-invalid={Boolean(fieldErrors.hostname)}
                aria-describedby={fieldErrors.hostname ? 'wpapm-sim-hostname-error' : undefined}
              />
              <FieldError id="wpapm-sim-hostname-error">{fieldErrors.hostname}</FieldError>
            </label>
            <label className={fieldClassName(fieldErrors.path)}>
              <span>{__('Path', 'ncdlabs-site-access-policies')}</span>
              <input
                id="wpapm-sim-path"
                value={form.path}
                onChange={(e) => {
                  setForm({ ...form, path: e.target.value });
                  setFieldErrors((prev) => ({ ...prev, path: '' }));
                }}
                aria-invalid={Boolean(fieldErrors.path)}
                aria-describedby={fieldErrors.path ? 'wpapm-sim-path-error' : undefined}
              />
              <FieldError id="wpapm-sim-path-error">{fieldErrors.path}</FieldError>
            </label>
            <label className="wpapm-field wpapm-field--narrow">
              <span>{__('Method', 'ncdlabs-site-access-policies')}</span>
              <select value={form.method} onChange={(e) => setForm({ ...form, method: e.target.value })}>
                {['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD'].map((m) => (
                  <option key={m} value={m}>
                    {m}
                  </option>
                ))}
              </select>
            </label>
          </div>

          <div className="wpapm-checkbox-stack">
            <label className="wpapm-checkbox">
              <input
                type="checkbox"
                checked={form.logged_in}
                onChange={(e) => setForm({ ...form, logged_in: e.target.checked })}
              />
              <span>{__('WordPress user logged in', 'ncdlabs-site-access-policies')}</span>
            </label>
            <label className="wpapm-checkbox">
              <input
                type="checkbox"
                checked={form.password_session}
                onChange={(e) => setForm({ ...form, password_session: e.target.checked })}
              />
              <span>{__('Valid password plugin session', 'ncdlabs-site-access-policies')}</span>
            </label>
            <label className="wpapm-checkbox">
              <input
                type="checkbox"
                checked={form.passkey_session}
                onChange={(e) => setForm({ ...form, passkey_session: e.target.checked })}
              />
              <span>{__('Valid passkey plugin session', 'ncdlabs-site-access-policies')}</span>
            </label>
            <label className="wpapm-checkbox">
              <input
                type="checkbox"
                checked={form.global_observe}
                onChange={(e) => setForm({ ...form, global_observe: e.target.checked })}
              />
              <span>{__('Global observe mode', 'ncdlabs-site-access-policies')}</span>
            </label>
            <label className="wpapm-checkbox">
              <input
                type="checkbox"
                checked={form.email_domain_ok}
                onChange={(e) => setForm({ ...form, email_domain_ok: e.target.checked })}
              />
              <span>{__('Email domain allowed (simulation)', 'ncdlabs-site-access-policies')}</span>
            </label>
            <label className="wpapm-checkbox">
              <input
                type="checkbox"
                checked={form.authorized_user}
                onChange={(e) => setForm({ ...form, authorized_user: e.target.checked })}
              />
              <span>{__('Authorized-user record (simulation)', 'ncdlabs-site-access-policies')}</span>
            </label>
          </div>

          <div className="wpapm-field-row">
            <div className="wpapm-field">
              <span>{__('WordPress user', 'ncdlabs-site-access-policies')}</span>
              <UserSelect
                value={form.wp_user_id}
                onChange={(value) =>
                  setForm({
                    ...form,
                    wp_user_id: value,
                    logged_in: Boolean(value) || form.logged_in,
                  })
                }
              />
            </div>
            <label className="wpapm-field">
              <span>{__('Email', 'ncdlabs-site-access-policies')}</span>
              <input value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} />
            </label>
          </div>

          <RoleMultiSelect
            label={__('Roles', 'ncdlabs-site-access-policies')}
            value={form.roles}
            onChange={(roles) => setForm({ ...form, roles })}
          />

          <label className="wpapm-field">
            <span>{__('Capabilities', 'ncdlabs-site-access-policies')} <span className="wpapm-field__optional">{__('(comma-separated)', 'ncdlabs-site-access-policies')}</span></span>
            <input
              value={form.capabilities}
              onChange={(e) => setForm({ ...form, capabilities: e.target.value })}
              placeholder={__('edit_posts, manage_options', 'ncdlabs-site-access-policies')}
            />
          </label>

          <AccessGroupMultiSelect
            label={__('Access groups', 'ncdlabs-site-access-policies')}
            value={form.access_group_ids}
            onChange={(ids) => setForm({ ...form, access_group_ids: ids })}
          />

          <div className="wpapm-field-row">
            <label className="wpapm-field wpapm-field--narrow">
              <span>{__('Session policy ID', 'ncdlabs-site-access-policies')}</span>
              <input
                value={form.session_policy_id}
                onChange={(e) => setForm({ ...form, session_policy_id: e.target.value })}
                placeholder={__('optional', 'ncdlabs-site-access-policies')}
              />
            </label>
            <label className="wpapm-field wpapm-field--narrow">
              <span>{__('IP', 'ncdlabs-site-access-policies')}</span>
              <input value={form.ip} onChange={(e) => setForm({ ...form, ip: e.target.value })} />
            </label>
            <label className="wpapm-field">
              <span>{__('Authentication method', 'ncdlabs-site-access-policies')} <span className="wpapm-field__optional">{__('(hint)', 'ncdlabs-site-access-policies')}</span></span>
              <select
                value={form.authentication_method}
                onChange={(e) => setForm({ ...form, authentication_method: e.target.value })}
              >
                <option value="">—</option>
                <option value="password">{__('Password', 'ncdlabs-site-access-policies')}</option>
                <option value="passkey">{__('Passkey', 'ncdlabs-site-access-policies')}</option>
                <option value="wordpress">{__('WordPress', 'ncdlabs-site-access-policies')}</option>
              </select>
            </label>
          </div>

          <details className="wpapm-field">
            <summary>{__('Advanced request context', 'ncdlabs-site-access-policies')}</summary>
            <p className="wpapm-field-hint">{__('JSON objects only. Secrets are redacted in reports; simulation never writes cookies.', 'ncdlabs-site-access-policies')}</p>
            <label className={fieldClassName(fieldErrors.query_json)}>
              <span>{__('Query parameters', 'ncdlabs-site-access-policies')}</span>
              <textarea
                id="wpapm-sim-query"
                rows={3}
                value={form.query_json}
                onChange={(e) => {
                  setForm({ ...form, query_json: e.target.value });
                  setFieldErrors((prev) => ({ ...prev, query_json: '' }));
                }}
                placeholder='{"preview":"1"}'
                aria-invalid={Boolean(fieldErrors.query_json)}
                aria-describedby={fieldErrors.query_json ? 'wpapm-sim-query-error' : undefined}
              />
              <FieldError id="wpapm-sim-query-error">{fieldErrors.query_json}</FieldError>
            </label>
            <label className={fieldClassName(fieldErrors.headers_json)}>
              <span>{__('Headers', 'ncdlabs-site-access-policies')}</span>
              <textarea
                id="wpapm-sim-headers"
                rows={3}
                value={form.headers_json}
                onChange={(e) => {
                  setForm({ ...form, headers_json: e.target.value });
                  setFieldErrors((prev) => ({ ...prev, headers_json: '' }));
                }}
                placeholder='{"accept":"text/html"}'
                aria-invalid={Boolean(fieldErrors.headers_json)}
                aria-describedby={fieldErrors.headers_json ? 'wpapm-sim-headers-error' : undefined}
              />
              <FieldError id="wpapm-sim-headers-error">{fieldErrors.headers_json}</FieldError>
            </label>
            <label className={fieldClassName(fieldErrors.cookies_json)}>
              <span>{__('Cookies', 'ncdlabs-site-access-policies')} <span className="wpapm-field__optional">{__('(optional)', 'ncdlabs-site-access-policies')}</span></span>
              <textarea
                id="wpapm-sim-cookies"
                rows={3}
                value={form.cookies_json}
                onChange={(e) => {
                  setForm({ ...form, cookies_json: e.target.value });
                  setFieldErrors((prev) => ({ ...prev, cookies_json: '' }));
                }}
                placeholder="{}"
                aria-invalid={Boolean(fieldErrors.cookies_json)}
                aria-describedby={fieldErrors.cookies_json ? 'wpapm-sim-cookies-error' : undefined}
              />
              <FieldError id="wpapm-sim-cookies-error">{fieldErrors.cookies_json}</FieldError>
            </label>
          </details>

          <h3 className="wpapm-section-title">{__('Scenarios', 'ncdlabs-site-access-policies')}</h3>
          <div className="wpapm-field-row">
            <label className="wpapm-field">
              <span>{__('Saved scenario', 'ncdlabs-site-access-policies')}</span>
              <select
                value={selectedScenarioId}
                onChange={(e) => {
                  const id = e.target.value;
                  if (id) loadScenario(id);
                  else {
                    setSelectedScenarioId('');
                    setScenarioName('');
                  }
                }}
              >
                <option value="">—</option>
                {scenarios.map((s) => (
                  <option key={s.id} value={s.id}>
                    {s.name}
                  </option>
                ))}
              </select>
            </label>
            <label className="wpapm-field">
              <span>{__('Scenario name', 'ncdlabs-site-access-policies')}</span>
              <input value={scenarioName} onChange={(e) => setScenarioName(e.target.value)} />
            </label>
          </div>
          <div className="wpapm-actions">
            <Button variant="secondary" disabled={busy} onClick={() => void duplicateScenario()}>
              {__('Duplicate', 'ncdlabs-site-access-policies')}
            </Button>
            <Button variant="danger-secondary" disabled={busy || !selectedScenarioId} onClick={() => void deleteScenario()}>
              {__('Delete', 'ncdlabs-site-access-policies')}
            </Button>
            <label className="wpapm-field">
              Import JSON
              <input
                type="file"
                accept="application/json,.json"
                onChange={(e) => {
                  const file = e.target.files?.[0];
                  if (file) void importScenarios(file);
                  e.target.value = '';
                }}
              />
            </label>
          </div>
        </section>

        <section className="wpapm-panel" aria-label={__('Simulation results', 'ncdlabs-site-access-policies')}>
          <div style={{ display: 'flex', justifyContent: 'space-between', gap: '1rem', alignItems: 'flex-start' }}>
            <div>
              <h2 className="wpapm-section-title">{__('Results', 'ncdlabs-site-access-policies')}</h2>
              <p className="wpapm-section-lead">{__('Outcome from the production Decision Engine.', 'ncdlabs-site-access-policies')}</p>
              {report ? (
                <p>
                  <Badge tone={toneFromOutcome(report.outcome || '')}>{report.outcome}</Badge>{' '}
                  <code>{report.reason_code}</code>
                </p>
              ) : (
                <p className="wpapm-section-lead">{__('Run a simulation to see the timeline.', 'ncdlabs-site-access-policies')}</p>
              )}
            </div>
            <PepperGuide
              compact
              size="large"
              context={{
                page: 'simulator',
                busy,
                outcome: report?.outcome ?? null,
              }}
            />
          </div>

          {diff && diff.length > 0 ? (
            <Alert variant="warning">
              Scenario differs from last saved report:
              <ul>
                {diff.map((c) => (
                  <li key={c.field}>
                    <strong>{c.field}</strong>: {String(c.before)} → {String(c.after)}
                  </li>
                ))}
              </ul>
            </Alert>
          ) : null}

          {report?.matched_policy ? (
            <p>
              Matched policy: <strong>{report.matched_policy.name}</strong> #{report.matched_policy.id}
            </p>
          ) : null}

          {report?.explanation ? (
            <Alert variant="info" title={__('Explain decision', 'ncdlabs-site-access-policies')}>
              {report.explanation}
            </Alert>
          ) : null}

          <button type="button" className="wpapm-btn wpapm-btn--ghost" onClick={() => toggle('timeline')}>
            {openSections.timeline
              ? __('Hide timeline', 'ncdlabs-site-access-policies')
              : __('Show timeline', 'ncdlabs-site-access-policies')}
          </button>
          {openSections.timeline && report?.timeline ? (
            <ol className="wpapm-sim-timeline">
              {report.timeline.map((step) => (
                <li key={step.id}>
                  <Badge tone={stepBadgeTone(step.status)}>{timelineKindLabel(step.kind)}</Badge>{' '}
                  {step.label}
                </li>
              ))}
            </ol>
          ) : null}

          <button type="button" className="wpapm-btn wpapm-btn--ghost" onClick={() => toggle('performance')}>
            {openSections.performance
              ? __('Hide performance', 'ncdlabs-site-access-policies')
              : __('Show performance', 'ncdlabs-site-access-policies')}
          </button>
          {openSections.performance && report?.performance ? (
            <ul>
              {Object.entries(report.performance).map(([k, v]) => (
                <li key={k}>
                  <code>{k}</code>: {String(v)}
                </li>
              ))}
            </ul>
          ) : null}

          <button type="button" className="wpapm-btn wpapm-btn--ghost" onClick={() => toggle('diagnostics')}>
            {openSections.diagnostics
              ? __('Hide diagnostics', 'ncdlabs-site-access-policies')
              : __('Show diagnostics', 'ncdlabs-site-access-policies')}
          </button>
          {openSections.diagnostics && report ? (
            <pre className="wpapm-code-block">{JSON.stringify(
              {
                authentication: report.authentication,
                authorization: report.authorization,
                challenge: report.challenge,
                diagnostics: report.diagnostics,
              },
              null,
              2
            )}</pre>
          ) : null}

          {raw ? (
            <details>
              <summary>{__('Raw response', 'ncdlabs-site-access-policies')}</summary>
              <pre className="wpapm-code-block">{JSON.stringify(raw, null, 2)}</pre>
            </details>
          ) : null}
        </section>
      </div>
    </>
  );
}
