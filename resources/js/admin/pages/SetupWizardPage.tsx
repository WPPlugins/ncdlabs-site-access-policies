import { useEffect, useMemo, useState, type CSSProperties } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { api } from '../lib/api';
import { PepperGuide } from '../components/Pepper';
import { PageHeader } from '../components/layout/PageHeader';
import { Alert } from '../components/feedback/Alert';
import { Button } from '../components/ui/Button';
import { PasswordInput } from '../components/ui/PasswordInput';
import { UserMultiSelect } from '../components/ui/UserMultiSelect';
import { RoleMultiSelect } from '../components/ui/RoleMultiSelect';

export type SetupAxisOption = {
  id: string;
  label: string;
  edition?: string;
  available?: boolean;
  upgrade?: string | null;
  requires_value?: boolean;
};

export type SetupRecipe = {
  id: string;
  label: string;
  description: string;
  edition: string;
  available: boolean;
  upgrade: string | null;
  fields: string[];
  defaults?: {
    scope_type: string;
    scope_value: string;
    who: string;
    posture: string;
  };
  suggested_who?: string[];
  suggested_scope?: string[];
};

type PreviewAction = { type: string; summary: string; detail?: string };

export type Draft = {
  who: string;
  posture: string;
  auth_methods: string[];
  auth_mode: string;
  scope_type: string;
  scope_value: string;
  roles: string[];
  user_ids: number[];
  password: string;
  include_passkey: boolean;
  session_duration: number;
  idle_timeout: number;
  email_domain: string;
  email_mode: string;
  group_name: string;
  authz_mode: string;
};

export const defaultDraft = (): Draft => ({
  who: 'gate',
  posture: 'enforce',
  auth_methods: ['password'],
  auth_mode: 'any',
  scope_type: 'entire_site',
  scope_value: '',
  roles: ['administrator', 'editor'],
  user_ids: window.wpapmAdmin?.user?.id ? [window.wpapmAdmin.user.id] : [],
  password: '',
  include_passkey: false,
  session_duration: 86400,
  idle_timeout: 3600,
  email_domain: '',
  email_mode: 'existing_only',
  group_name: 'Setup Group',
  authz_mode: 'allow_all',
});

export function draftPayload(recipe: string, draft: Draft) {
  const userIds = [...new Set(draft.user_ids.filter((n) => Number.isFinite(n) && n > 0))];

  return {
    recipe,
    mode: recipe,
    who: draft.who,
    posture: draft.posture,
    auth_methods: draft.auth_methods,
    auth_mode: draft.auth_mode,
    scope_type: draft.scope_type,
    scope_value: draft.scope_value,
    roles: draft.roles,
    user_ids: userIds,
    password: draft.password,
    include_passkey: draft.include_passkey,
    deny_default: draft.posture === 'lockdown',
    global_observe: draft.posture === 'observe',
    session_duration: draft.session_duration,
    idle_timeout: draft.idle_timeout,
    email_domain: draft.email_domain,
    email_mode: draft.email_mode,
    group_name: draft.group_name,
    authz_mode: draft.authz_mode,
  };
}

export function draftFromRecipe(recipe: SetupRecipe): Draft {
  const next = defaultDraft();
  const d = recipe.defaults;
  if (d) {
    next.scope_type = d.scope_type;
    next.scope_value = d.scope_value;
    next.who = d.who;
    next.posture = d.posture;
  }
  if (next.who === 'staff' || next.who === 'users' || next.who === 'roles') {
    next.auth_methods = ['wordpress_login'];
  }
  if (next.who === 'custom') {
    next.auth_methods = ['password'];
    next.authz_mode = 'allow_all';
  }
  if (recipe.id === 'lockdown') {
    next.roles = ['administrator'];
  }
  return next;
}

export function composeSummary(draft: Draft): string {
  const where =
    draft.scope_type === 'entire_site'
      ? 'Entire site'
      : draft.scope_value || draft.scope_type;
  const whoLabels: Record<string, string> = {
    gate: 'Shared password',
    staff: 'Any logged-in user',
    users: 'Specific users',
    roles: 'Specific roles',
    email_domain: 'Email domain',
    access_groups: 'Access groups',
    idp: 'Identity provider',
    custom: 'Custom access',
    none: 'Observe only',
  };
  const postureLabels: Record<string, string> = {
    enforce: 'Enforce',
    observe: 'Observe',
    lockdown: 'Lockdown',
  };
  return `${where} · ${whoLabels[draft.who] || draft.who} · ${postureLabels[draft.posture] || draft.posture}`;
}

export function SetupWizardPage() {
  const navigate = useNavigate();
  const [recipes, setRecipes] = useState<SetupRecipe[]>([]);
  const [whoOptions, setWhoOptions] = useState<SetupAxisOption[]>([]);
  const [lastSetupMode, setLastSetupMode] = useState('');
  const [recipeId, setRecipeId] = useState<string | null>(null);
  const [phase, setPhase] = useState<'pick' | 'configure' | 'confirm'>('pick');
  const [draft, setDraft] = useState<Draft>(defaultDraft);
  const [actions, setActions] = useState<PreviewAction[]>([]);
  const [note, setNote] = useState('');
  const [composedLabel, setComposedLabel] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState('');

  const selected = useMemo(() => recipes.find((m) => m.id === recipeId) || null, [recipes, recipeId]);

  useEffect(() => {
    api<{
      modes: SetupRecipe[];
      recipes?: SetupRecipe[];
      axes?: { who: SetupAxisOption[] };
      setup_mode?: string;
    }>('/setup/modes')
      .then((r) => {
        setRecipes(r.recipes || r.modes);
        setWhoOptions(r.axes?.who || []);
        setLastSetupMode(r.setup_mode || '');
      })
      .catch((e: Error) => setError(e.message));
  }, []);

  const setField = <K extends keyof Draft>(key: K, value: Draft[K]) => {
    setDraft((d) => ({ ...d, [key]: value }));
  };

  const toggleMethod = (method: string) => {
    setDraft((d) => {
      const has = d.auth_methods.includes(method);
      const next = has ? d.auth_methods.filter((m) => m !== method) : [...d.auth_methods, method];
      return { ...d, auth_methods: next.length ? next : ['password'] };
    });
  };

  const chooseRecipe = (recipe: SetupRecipe) => {
    if (!recipe.available) return;
    setRecipeId(recipe.id);
    setError('');
    setDraft(draftFromRecipe(recipe));
    setPhase('configure');
  };

  const resetForm = () => {
    if (!selected) return;
    setError('');
    setDraft(draftFromRecipe(selected));
  };

  const goConfirm = async () => {
    if (!recipeId) return;
    setBusy(true);
    setError('');
    try {
      const preview = await api<{
        actions: PreviewAction[];
        note?: string;
        composed_label?: string;
      }>('/setup/preview', {
        method: 'POST',
        body: JSON.stringify(draftPayload(recipeId, draft)),
      });
      setActions(preview.actions);
      setNote(preview.note || '');
      setComposedLabel(preview.composed_label || composeSummary(draft));
      setPhase('confirm');
    } catch (e) {
      setError((e as Error).message);
    } finally {
      setBusy(false);
    }
  };

  const apply = async () => {
    if (!recipeId) return;
    setBusy(true);
    setError('');
    try {
      await api('/setup/apply', {
        method: 'POST',
        body: JSON.stringify(draftPayload(recipeId, draft)),
      });
      setMsg('Setup applied successfully.');
      navigate('/');
    } catch (e) {
      setError((e as Error).message);
    } finally {
      setBusy(false);
    }
  };

  const skip = async () => {
    setBusy(true);
    try {
      await api('/setup/skip', { method: 'POST', body: '{}' });
      navigate('/');
    } catch (e) {
      setError((e as Error).message);
    } finally {
      setBusy(false);
    }
  };

  const showAxes = selected && selected.id !== 'idp';
  const showSession = selected && selected.id !== 'idp' && !(draft.who === 'none' && draft.posture === 'observe');
  const summary = composeSummary(draft);

  return (
    <div className="wpapm-setup">
      <PageHeader
        title="Setup Assistant"
        description="Choose how you want to protect this site. Everything can be changed later."
        secondaryActions={
          <Button variant="secondary" disabled={busy} onClick={() => void skip()}>
            Skip for now
          </Button>
        }
      />

      <ol className="wpapm-wizard-steps" aria-label="Setup progress">
        {(['Choose Recipe', 'Configure', 'Confirm'] as const).map((label, idx, all) => {
          const current = phase === 'pick' ? 0 : phase === 'configure' ? 1 : 2;
          const active = idx === current;
          const done = idx < current;
          const pendingN = all.length - current - 1;
          const pendingStyle =
            !active && !done && pendingN > 0
              ? ({
                  '--wpapm-pending-i': idx - current - 1,
                  '--wpapm-pending-n': pendingN,
                } as CSSProperties)
              : undefined;
          return (
            <li
              key={label}
              className={active ? 'active' : done ? 'done' : undefined}
              aria-current={active ? 'step' : undefined}
              style={pendingStyle}
            >
              {label}
            </li>
          );
        })}
      </ol>

      {error ? (
        <Alert variant="danger" title="Setup error" role="alert" onDismiss={() => setError('')}>
          {error}
        </Alert>
      ) : null}
      {msg ? (
        <Alert variant="success" role="status" onDismiss={() => setMsg('')}>
          {msg}
        </Alert>
      ) : null}

      {phase === 'pick' && (
        <div className="wpapm-panel">
          <div className="wpapm-setup-intro">
            <PepperGuide context={{ page: 'setup' }} size="medium" compact />
            <div>
              <h2 className="wpapm-section-title">How should access work?</h2>
              <p className="wpapm-section-lead">
                Pick a starting recipe. You can combine scope and access next.
              </p>
            </div>
          </div>
          <div className="wpapm-setup-grid">
            {recipes.map((recipe) => (
              <button
                key={recipe.id}
                type="button"
                className={`wpapm-setup-card${!recipe.available ? ' disabled' : ''}${
                  lastSetupMode === recipe.id ? ' wpapm-setup-card--last' : ''
                }`}
                disabled={!recipe.available}
                onClick={() => chooseRecipe(recipe)}
                aria-disabled={!recipe.available}
              >
                <div className="wpapm-setup-card-top">
                  <strong>{recipe.label}</strong>
                  {recipe.edition !== 'free' ? <span className="wpapm-badge">{recipe.edition}</span> : null}
                  {lastSetupMode === recipe.id ? <span className="wpapm-badge">Last used</span> : null}
                </div>
                <p>{recipe.description}</p>
                {!recipe.available ? (
                  <span className="wpapm-setup-upgrade">
                    Premium ({recipe.upgrade || recipe.edition}) — not in Free
                  </span>
                ) : (
                  <span className="wpapm-setup-cta">Select</span>
                )}
              </button>
            ))}
          </div>
        </div>
      )}

      {phase === 'configure' && selected && (
        <div className="wpapm-panel">
          <h2 className="wpapm-section-title">{selected.label}</h2>
          <p className="wpapm-section-lead">{selected.description}</p>
          {showAxes ? <p className="wpapm-section-lead">{summary}</p> : null}

          {selected.id === 'idp' ? (
            <p className="wpapm-field-hint">
              SSO setup uses the Premium companion (Enterprise).
            </p>
          ) : null}

          {showAxes ? (
            <>
              <div className="wpapm-field">
                <label htmlFor="wpapm-scope-type">Where should this apply?</label>
                <select
                  id="wpapm-scope-type"
                  value={draft.scope_type}
                  onChange={(e) => setField('scope_type', e.target.value)}
                >
                  <option value="entire_site">Entire site</option>
                  <option value="hostname">Hostname</option>
                  <option value="path">Path</option>
                  <option value="hostname_path">Hostname + path</option>
                </select>
              </div>
              {draft.scope_type !== 'entire_site' ? (
                <div className="wpapm-field">
                  <label htmlFor="wpapm-scope-value">Scope value</label>
                  <input
                    id="wpapm-scope-value"
                    value={draft.scope_value}
                    onChange={(e) => setField('scope_value', e.target.value)}
                    placeholder={draft.scope_type === 'path' ? '/private/*' : 'staging.example.com'}
                  />
                </div>
              ) : null}

              <div className="wpapm-field">
                <label htmlFor="wpapm-who">Who can get in?</label>
                <select
                  id="wpapm-who"
                  value={draft.who === 'none' ? 'none' : draft.who}
                  onChange={(e) => {
                    const who = e.target.value;
                    setDraft((d) => ({
                      ...d,
                      who,
                      auth_methods:
                        who === 'gate' || who === 'custom'
                          ? d.auth_methods.includes('password')
                            ? d.auth_methods
                            : ['password']
                          : ['wordpress_login'],
                      posture: who === 'none' ? 'observe' : d.posture === 'observe' && who !== 'none' ? d.posture : d.posture,
                    }));
                  }}
                >
                  {draft.who === 'none' || selected.id === 'observe' ? (
                    <option value="none">Observe only (no gate)</option>
                  ) : null}
                  {(whoOptions.length
                    ? whoOptions
                    : [
                        { id: 'gate', label: 'Shared password', available: true },
                        { id: 'staff', label: 'Any logged-in user', available: true },
                        { id: 'users', label: 'Specific users', available: true },
                        { id: 'roles', label: 'Specific roles', available: true },
                        { id: 'custom', label: 'Custom (methods + authorization)', available: true },
                        { id: 'email_domain', label: 'Email domain', available: false, edition: 'pro' },
                        { id: 'access_groups', label: 'Access groups', available: false, edition: 'pro' },
                        { id: 'idp', label: 'Identity provider (SSO)', available: false, edition: 'enterprise' },
                      ]
                  ).map((opt) => (
                    <option key={opt.id} value={opt.id} disabled={opt.available === false}>
                      {opt.label}
                      {opt.available === false
                        ? ` (Premium: ${opt.upgrade || opt.edition})`
                        : ''}
                    </option>
                  ))}
                </select>
              </div>

              <div className="wpapm-field">
                <label htmlFor="wpapm-posture">How hard should it gate?</label>
                <select
                  id="wpapm-posture"
                  value={draft.posture}
                  onChange={(e) => {
                    const posture = e.target.value;
                    setDraft((d) => ({
                      ...d,
                      posture,
                      who: posture !== 'observe' && d.who === 'none' ? 'gate' : d.who,
                    }));
                  }}
                >
                  <option value="enforce">Enforce now</option>
                  <option value="observe">Observe only</option>
                  <option value="lockdown">Lockdown unmatched traffic</option>
                </select>
              </div>
            </>
          ) : null}

          {draft.who === 'custom' ? (
            <>
              <fieldset className="wpapm-field">
                <legend>Sign-in methods</legend>
                <div className="wpapm-checkbox-stack">
                  {['password', 'passkey', 'wordpress_login'].map((m) => (
                    <label key={m} className="wpapm-checkbox">
                      <input type="checkbox" checked={draft.auth_methods.includes(m)} onChange={() => toggleMethod(m)} />
                      {m.replace('_', ' ')}
                    </label>
                  ))}
                </div>
              </fieldset>
              <div className="wpapm-field">
                <label htmlFor="wpapm-auth-mode">Combination</label>
                <select
                  id="wpapm-auth-mode"
                  value={draft.auth_mode}
                  onChange={(e) => setField('auth_mode', e.target.value)}
                >
                  <option value="any">Any selected method</option>
                  <option value="all">All selected methods</option>
                  <option value="one">One selected method</option>
                </select>
              </div>
              <div className="wpapm-field">
                <label htmlFor="wpapm-authz-mode">Who may access after sign-in</label>
                <select
                  id="wpapm-authz-mode"
                  value={draft.authz_mode}
                  onChange={(e) => setField('authz_mode', e.target.value)}
                >
                  <option value="allow_all">Anyone who signs in</option>
                  <option value="any_logged_in">Any logged-in WordPress user</option>
                  <option value="default_deny">Only selected roles / users</option>
                </select>
              </div>
            </>
          ) : null}

          {draft.who === 'gate' ? (
            <>
              <div className="wpapm-field">
                <label htmlFor="wpapm-setup-password">
                  Vault password <span className="wpapm-field__optional">(optional)</span>
                </label>
                <PasswordInput
                  id="wpapm-setup-password"
                  autoComplete="new-password"
                  value={draft.password}
                  onChange={(e) => setField('password', e.target.value)}
                  placeholder="At least 8 characters"
                />
                <p className="wpapm-field-hint">
                  Saved to the Passwords vault and assigned to this setup policy. Leave blank to assign later
                  from Passwords or the policy editor.
                </p>
              </div>
              <div className="wpapm-checkbox-stack">
                <label className="wpapm-checkbox">
                  <input
                    type="checkbox"
                    checked={draft.include_passkey}
                    onChange={(e) => setField('include_passkey', e.target.checked)}
                  />
                  Also allow passkeys
                </label>
              </div>
            </>
          ) : null}

          {draft.who === 'roles' || (draft.who === 'custom' && draft.authz_mode === 'default_deny') ? (
            <RoleMultiSelect
              id="wpapm-roles"
              label="Roles to authorize"
              value={draft.roles}
              onChange={(roles) => setField('roles', roles)}
            />
          ) : null}

          {draft.who === 'users' || (draft.who === 'custom' && draft.authz_mode === 'default_deny') ? (
            <UserMultiSelect
              id="wpapm-user-ids"
              label="Users to authorize"
              value={draft.user_ids}
              onChange={(ids) => setField('user_ids', ids)}
              hint={
                window.wpapmAdmin?.user?.id
                  ? `Defaults to your account (${window.wpapmAdmin.user.name || `user ${window.wpapmAdmin.user.id}`}).`
                  : undefined
              }
            />
          ) : null}

          {draft.who === 'email_domain' ? (
            <>
              <div className="wpapm-field">
                <label htmlFor="wpapm-email-domain">Company email domain</label>
                <input
                  id="wpapm-email-domain"
                  value={draft.email_domain}
                  onChange={(e) => setField('email_domain', e.target.value)}
                  placeholder="example.com"
                />
              </div>
              <div className="wpapm-field">
                <label htmlFor="wpapm-email-mode">Domain mode</label>
                <select
                  id="wpapm-email-mode"
                  value={draft.email_mode}
                  onChange={(e) => setField('email_mode', e.target.value)}
                >
                  <option value="existing_only">Existing WordPress users only</option>
                  <option value="create">Allow and create WordPress users</option>
                </select>
              </div>
            </>
          ) : null}

          {draft.who === 'access_groups' ? (
            <div className="wpapm-field">
              <label htmlFor="wpapm-group-name">Access Group name</label>
              <input
                id="wpapm-group-name"
                value={draft.group_name}
                onChange={(e) => setField('group_name', e.target.value)}
              />
            </div>
          ) : null}

          {showSession ? (
            <div className="wpapm-field-row">
              <div className="wpapm-field wpapm-field--narrow">
                <label htmlFor="wpapm-session">Session duration (seconds)</label>
                <input
                  id="wpapm-session"
                  type="number"
                  min={60}
                  step={60}
                  value={draft.session_duration}
                  onChange={(e) => setField('session_duration', Number(e.target.value))}
                />
              </div>
              <div className="wpapm-field wpapm-field--narrow">
                <label htmlFor="wpapm-idle">Idle timeout (seconds)</label>
                <input
                  id="wpapm-idle"
                  type="number"
                  min={60}
                  step={60}
                  value={draft.idle_timeout}
                  onChange={(e) => setField('idle_timeout', Number(e.target.value))}
                />
              </div>
            </div>
          ) : null}

          <div className="wpapm-actions wpapm-actions--form">
            <Button variant="danger" className="wpapm-actions__destructive" disabled={busy} onClick={resetForm}>
              Reset form
            </Button>
            <Button variant="secondary" onClick={() => setPhase('pick')}>
              Back
            </Button>
            <Button loading={busy} onClick={() => void goConfirm()}>
              Review changes
            </Button>
          </div>
        </div>
      )}

      {phase === 'confirm' && selected && (
        <div className="wpapm-panel">
          <h2 className="wpapm-section-title">Confirm setup — {composedLabel || selected.label}</h2>
          <p className="wpapm-section-lead">{note}</p>
          <ul className="wpapm-setup-actions">
            {actions.map((action, idx) => (
              <li key={`${action.type}-${idx}`}>
                <strong>✓</strong> {action.summary}
                {action.detail ? <div className="wpapm-field-hint">{action.detail}</div> : null}
              </li>
            ))}
          </ul>
          <div className="wpapm-actions wpapm-actions--end">
            <Button variant="secondary" onClick={() => setPhase('configure')}>
              Back
            </Button>
            <Button loading={busy} disabled={!selected.available} onClick={() => void apply()}>
              Apply setup
            </Button>
          </div>
          <p className="wpapm-field-hint">
            Prefer fine-tuning later? <Link to="/policies">Open Policies</Link> after apply.
          </p>
        </div>
      )}
    </div>
  );
}
