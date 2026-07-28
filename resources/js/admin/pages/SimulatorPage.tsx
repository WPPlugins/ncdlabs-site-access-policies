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
      setMsg(e.message || 'Could not load saved scenarios.');
    });
  }, [loadScenarios]);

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
      query: parseJsonObject(form.query_json, 'Query parameters'),
      headers: parseJsonObject(form.headers_json, 'Headers'),
      cookies: parseJsonObject(form.cookies_json, 'Cookies'),
    };
  };

  const run = async () => {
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
      setMsg(e instanceof Error ? e.message : 'Simulation failed');
    } finally {
      setBusy(false);
    }
  };

  const saveScenario = async () => {
    setBusy(true);
    try {
      const saved = await api<Scenario>('/simulator/scenarios', {
        method: 'POST',
        body: JSON.stringify({
          id: selectedScenarioId || undefined,
          name: scenarioName || 'Untitled scenario',
          request: buildPayload(),
          last_report: report ?? undefined,
        }),
      });
      setSelectedScenarioId(saved.id);
      setScenarioName(saved.name);
      await loadScenarios();
      setMsg('Scenario saved');
    } catch (e) {
      setMsg(e instanceof Error ? e.message : 'Save failed');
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
      setMsg('Scenario deleted');
    } catch (e) {
      setMsg(e instanceof Error ? e.message : 'Delete failed');
    } finally {
      setBusy(false);
    }
  };

  const duplicateScenario = async () => {
    setBusy(true);
    try {
      const saved = await api<Scenario>('/simulator/scenarios', {
        method: 'POST',
        body: JSON.stringify({
          name: `${scenarioName || 'Untitled scenario'} (copy)`,
          request: buildPayload(),
          last_report: report ?? undefined,
        }),
      });
      setSelectedScenarioId(saved.id);
      setScenarioName(saved.name);
      await loadScenarios();
      setMsg('Scenario duplicated');
    } catch (e) {
      setMsg(e instanceof Error ? e.message : 'Duplicate failed');
    } finally {
      setBusy(false);
    }
  };

  const exportScenarios = async () => {
    const data = await api<Record<string, unknown>>('/simulator/scenarios/export');
    const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'wpapm-simulator-scenarios.json';
    a.click();
    URL.revokeObjectURL(url);
  };

  const importScenarios = async (file: File) => {
    const text = await file.text();
    const parsed = JSON.parse(text) as { scenarios?: unknown[] };
    await api('/simulator/scenarios/import', {
      method: 'POST',
      body: JSON.stringify({ scenarios: parsed.scenarios ?? [] }),
    });
    await loadScenarios();
    setMsg('Scenarios imported');
  };

  const toggle = (key: string) =>
    setOpenSections((prev) => ({ ...prev, [key]: !prev[key] }));

  return (
    <>
      <PageHeader
        title="Policy Simulator"
        description="Try sample requests through the same decision pipeline used in production — without changing sessions or cookies."
        primaryAction={
          <Button variant="primary" loading={busy} onClick={() => void run()}>
            Run simulation
          </Button>
        }
        secondaryActions={
          <>
            <Button variant="secondary" disabled={busy} onClick={() => void saveScenario()}>
              Save scenario
            </Button>
            <Button variant="tertiary" disabled={busy} onClick={() => void exportScenarios()}>
              Export
            </Button>
          </>
        }
      />

      {msg ? (
        <Alert variant={msg.toLowerCase().includes('fail') ? 'danger' : 'success'}>{msg}</Alert>
      ) : null}

      <div className="wpapm-sim-layout">
        <section className="wpapm-panel" aria-label="Simulation request">
          <h2 className="wpapm-section-title">Request</h2>
          <p className="wpapm-section-lead">Describe the visitor context. Nothing here mutates production state.</p>

          <div className="wpapm-field-row">
            <label className="wpapm-field">
              <span>Hostname</span>
              <input value={form.hostname} onChange={(e) => setForm({ ...form, hostname: e.target.value })} />
            </label>
            <label className="wpapm-field">
              <span>Path</span>
              <input value={form.path} onChange={(e) => setForm({ ...form, path: e.target.value })} />
            </label>
            <label className="wpapm-field wpapm-field--narrow">
              <span>Method</span>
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
              <span>WordPress user logged in</span>
            </label>
            <label className="wpapm-checkbox">
              <input
                type="checkbox"
                checked={form.password_session}
                onChange={(e) => setForm({ ...form, password_session: e.target.checked })}
              />
              <span>Valid password plugin session</span>
            </label>
            <label className="wpapm-checkbox">
              <input
                type="checkbox"
                checked={form.passkey_session}
                onChange={(e) => setForm({ ...form, passkey_session: e.target.checked })}
              />
              <span>Valid passkey plugin session</span>
            </label>
            <label className="wpapm-checkbox">
              <input
                type="checkbox"
                checked={form.global_observe}
                onChange={(e) => setForm({ ...form, global_observe: e.target.checked })}
              />
              <span>Global observe mode</span>
            </label>
            <label className="wpapm-checkbox">
              <input
                type="checkbox"
                checked={form.email_domain_ok}
                onChange={(e) => setForm({ ...form, email_domain_ok: e.target.checked })}
              />
              <span>Email domain allowed (simulation)</span>
            </label>
            <label className="wpapm-checkbox">
              <input
                type="checkbox"
                checked={form.authorized_user}
                onChange={(e) => setForm({ ...form, authorized_user: e.target.checked })}
              />
              <span>Authorized-user record (simulation)</span>
            </label>
          </div>

          <div className="wpapm-field-row">
            <div className="wpapm-field">
              <span>WordPress user</span>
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
              <span>Email</span>
              <input value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} />
            </label>
          </div>

          <RoleMultiSelect
            label="Roles"
            value={form.roles}
            onChange={(roles) => setForm({ ...form, roles })}
          />

          <label className="wpapm-field">
            <span>Capabilities <span className="wpapm-field__optional">(comma-separated)</span></span>
            <input
              value={form.capabilities}
              onChange={(e) => setForm({ ...form, capabilities: e.target.value })}
              placeholder="edit_posts, manage_options"
            />
          </label>

          <AccessGroupMultiSelect
            label="Access groups"
            value={form.access_group_ids}
            onChange={(ids) => setForm({ ...form, access_group_ids: ids })}
          />

          <div className="wpapm-field-row">
            <label className="wpapm-field wpapm-field--narrow">
              <span>Session policy ID</span>
              <input
                value={form.session_policy_id}
                onChange={(e) => setForm({ ...form, session_policy_id: e.target.value })}
                placeholder="optional"
              />
            </label>
            <label className="wpapm-field wpapm-field--narrow">
              <span>IP</span>
              <input value={form.ip} onChange={(e) => setForm({ ...form, ip: e.target.value })} />
            </label>
            <label className="wpapm-field">
              <span>Authentication method <span className="wpapm-field__optional">(hint)</span></span>
              <select
                value={form.authentication_method}
                onChange={(e) => setForm({ ...form, authentication_method: e.target.value })}
              >
                <option value="">—</option>
                <option value="password">password</option>
                <option value="passkey">passkey</option>
                <option value="wordpress">wordpress</option>
              </select>
            </label>
          </div>

          <details className="wpapm-field">
            <summary>Advanced request context</summary>
            <p className="wpapm-field-hint">JSON objects only. Secrets are redacted in reports; simulation never writes cookies.</p>
            <label className="wpapm-field">
              <span>Query parameters</span>
              <textarea
                rows={3}
                value={form.query_json}
                onChange={(e) => setForm({ ...form, query_json: e.target.value })}
                placeholder='{"preview":"1"}'
              />
            </label>
            <label className="wpapm-field">
              <span>Headers</span>
              <textarea
                rows={3}
                value={form.headers_json}
                onChange={(e) => setForm({ ...form, headers_json: e.target.value })}
                placeholder='{"accept":"text/html"}'
              />
            </label>
            <label className="wpapm-field">
              <span>Cookies <span className="wpapm-field__optional">(optional)</span></span>
              <textarea
                rows={3}
                value={form.cookies_json}
                onChange={(e) => setForm({ ...form, cookies_json: e.target.value })}
                placeholder="{}"
              />
            </label>
          </details>

          <h3 className="wpapm-section-title">Scenarios</h3>
          <div className="wpapm-field-row">
            <label className="wpapm-field">
              <span>Saved scenario</span>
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
              <span>Scenario name</span>
              <input value={scenarioName} onChange={(e) => setScenarioName(e.target.value)} />
            </label>
          </div>
          <div className="wpapm-actions">
            <Button variant="secondary" disabled={busy} onClick={() => void duplicateScenario()}>
              Duplicate
            </Button>
            <Button variant="danger-secondary" disabled={busy || !selectedScenarioId} onClick={() => void deleteScenario()}>
              Delete
            </Button>
            <label className="wpapm-btn secondary">
              Import JSON
              <input
                type="file"
                accept="application/json,.json"
                hidden
                onChange={(e) => {
                  const file = e.target.files?.[0];
                  if (file) void importScenarios(file);
                  e.target.value = '';
                }}
              />
            </label>
          </div>
        </section>

        <section className="wpapm-panel" aria-label="Simulation results">
          <div style={{ display: 'flex', justifyContent: 'space-between', gap: '1rem', alignItems: 'flex-start' }}>
            <div>
              <h2 className="wpapm-section-title">Results</h2>
              <p className="wpapm-section-lead">Outcome from the production Decision Engine.</p>
              {report ? (
                <p>
                  <Badge tone={toneFromOutcome(report.outcome || '')}>{report.outcome}</Badge>{' '}
                  <code>{report.reason_code}</code>
                </p>
              ) : (
                <p className="wpapm-section-lead">Run a simulation to see the timeline.</p>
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
            <Alert variant="info" title="Explain decision">
              {report.explanation}
            </Alert>
          ) : null}

          <button type="button" className="wpapm-btn wpapm-btn--ghost" onClick={() => toggle('timeline')}>
            {openSections.timeline ? 'Hide' : 'Show'} timeline
          </button>
          {openSections.timeline && report?.timeline ? (
            <ol className="wpapm-sim-timeline">
              {report.timeline.map((step) => (
                <li key={step.id}>
                  <Badge tone={stepBadgeTone(step.status)}>{step.kind}</Badge>{' '}
                  {step.label}
                </li>
              ))}
            </ol>
          ) : null}

          <button type="button" className="wpapm-btn wpapm-btn--ghost" onClick={() => toggle('performance')}>
            {openSections.performance ? 'Hide' : 'Show'} performance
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
            {openSections.diagnostics ? 'Hide' : 'Show'} diagnostics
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
              <summary>Raw response</summary>
              <pre className="wpapm-code-block">{JSON.stringify(raw, null, 2)}</pre>
            </details>
          ) : null}
        </section>
      </div>
    </>
  );
}
