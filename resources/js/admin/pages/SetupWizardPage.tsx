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
import { hasFeature } from '../lib/features';
import { EditionBadge, GatedCheckbox, LockedEditionPills } from '../components/ui/EditionBadge';
import { FieldError } from '../components/ui/FieldError';
import {
  emailDomainError,
  fieldClassName,
  focusFirstError,
  hasFieldErrors,
  IDLE_TIMEOUT_MIN_SECONDS,
  loginUrlError,
  minNumberError,
  passwordError,
  requiredText,
  SESSION_DURATION_MIN_SECONDS,
  setupScopeError,
  type FieldErrors,
} from '../lib/formValidation';
import { __, sprintf } from '../lib/i18n';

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
  login_url: string;
  ncdlabs_admin_menu: boolean;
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
  group_name: __('Setup Group', 'ncdlabs-site-access-policies'),
  authz_mode: 'allow_all',
  login_url: '',
  ncdlabs_admin_menu: false,
});

export function draftPayload(recipe: string, draft: Draft) {
  const userIds = [...new Set(draft.user_ids.filter((n) => Number.isFinite(n) && n > 0))];
  const passkeysUnlocked = hasFeature('passkeys');
  const auth_methods = passkeysUnlocked
    ? draft.auth_methods
    : draft.auth_methods.filter((method) => method !== 'passkey');

  return {
    recipe,
    mode: recipe,
    who: draft.who,
    posture: draft.posture,
    auth_methods,
    auth_mode: draft.auth_mode,
    scope_type: draft.scope_type,
    scope_value: draft.scope_value,
    roles: draft.roles,
    user_ids: userIds,
    password: draft.password,
    include_passkey: passkeysUnlocked && draft.include_passkey,
    deny_default: draft.posture === 'lockdown',
    global_observe: draft.posture === 'observe',
    session_duration: draft.session_duration,
    idle_timeout: draft.idle_timeout,
    email_domain: draft.email_domain,
    email_mode: draft.email_mode,
    group_name: draft.group_name,
    authz_mode: draft.authz_mode,
    login_url: draft.login_url,
    ncdlabs_admin_menu: draft.ncdlabs_admin_menu,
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
      ? __('Entire site', 'ncdlabs-site-access-policies')
      : draft.scope_value || draft.scope_type;
  const whoLabels: Record<string, string> = {
    gate: __('Shared password', 'ncdlabs-site-access-policies'),
    staff: __('Any logged-in user', 'ncdlabs-site-access-policies'),
    users: __('Specific users', 'ncdlabs-site-access-policies'),
    roles: __('Specific roles', 'ncdlabs-site-access-policies'),
    email_domain: __('Email domain', 'ncdlabs-site-access-policies'),
    access_groups: __('Access groups', 'ncdlabs-site-access-policies'),
    idp: __('Identity provider', 'ncdlabs-site-access-policies'),
    custom: __('Custom access', 'ncdlabs-site-access-policies'),
    none: __('Observe only', 'ncdlabs-site-access-policies'),
  };
  const postureLabels: Record<string, string> = {
    enforce: __('Enforce', 'ncdlabs-site-access-policies'),
    observe: __('Observe', 'ncdlabs-site-access-policies'),
    lockdown: __('Lockdown', 'ncdlabs-site-access-policies'),
  };
  return sprintf(
    __('%1$s · %2$s · %3$s', 'ncdlabs-site-access-policies'),
    where,
    whoLabels[draft.who] || draft.who,
    postureLabels[draft.posture] || draft.posture
  );
}

export function draftNeedsWordPressLogin(draft: Draft): boolean {
  if (['staff', 'users', 'roles', 'email_domain', 'access_groups', 'idp'].includes(draft.who)) {
    return true;
  }
  return draft.who === 'custom' && draft.auth_methods.includes('wordpress_login');
}

const SETUP_FIELD_IDS: Record<string, string> = {
  scope_value: 'wpapm-scope-value',
  password: 'wpapm-setup-password',
  auth_methods: 'wpapm-setup-auth-methods',
  user_ids: 'wpapm-user-ids',
  roles: 'wpapm-roles',
  email_domain: 'wpapm-email-domain',
  group_name: 'wpapm-group-name',
  login_url: 'wpapm-setup-login-url',
  session_duration: 'wpapm-session',
  idle_timeout: 'wpapm-idle',
};

export function validateSetupDraft(
  draft: Draft,
  options: { showLoginUrl?: boolean; showSession?: boolean } = {}
): FieldErrors {
  const errors: FieldErrors = {};
  const scope = setupScopeError(draft.scope_type, draft.scope_value);
  if (scope) {
    errors.scope_value = scope;
  }

  if (draft.who === 'gate') {
    const pw = passwordError(draft.password);
    if (pw) {
      errors.password = pw;
    }
  }

  if (draft.who === 'custom' && draft.auth_methods.length === 0) {
    errors.auth_methods = __('Select at least one sign-in method.', 'ncdlabs-site-access-policies');
  }

  if (draft.who === 'users' && draft.user_ids.length === 0) {
    errors.user_ids = __('Authorize at least one WordPress user.', 'ncdlabs-site-access-policies');
  }

  if (draft.who === 'roles' && draft.roles.length === 0) {
    errors.roles = __('Select at least one role.', 'ncdlabs-site-access-policies');
  }

  if (draft.who === 'custom' && draft.authz_mode === 'default_deny') {
    if (draft.roles.length === 0 && draft.user_ids.length === 0) {
      errors.roles = __('Select at least one role or user.', 'ncdlabs-site-access-policies');
      errors.user_ids = __('Select at least one role or user.', 'ncdlabs-site-access-policies');
    }
  }

  if (draft.who === 'email_domain') {
    const domain = emailDomainError(draft.email_domain);
    if (domain) {
      errors.email_domain = domain;
    }
  }

  if (draft.who === 'access_groups') {
    const group = requiredText(draft.group_name, __('Enter an Access Group name.', 'ncdlabs-site-access-policies'));
    if (group) {
      errors.group_name = group;
    }
  }

  const showLoginUrl = options.showLoginUrl ?? draftNeedsWordPressLogin(draft);
  if (showLoginUrl) {
    const login = loginUrlError(draft.login_url);
    if (login) {
      errors.login_url = login;
    }
  }

  if (options.showSession !== false) {
    const session = minNumberError(
      draft.session_duration,
      SESSION_DURATION_MIN_SECONDS,
      __('Session duration must be at least 300 seconds.', 'ncdlabs-site-access-policies')
    );
    if (session) {
      errors.session_duration = session;
    }
    const idle = minNumberError(
      draft.idle_timeout,
      IDLE_TIMEOUT_MIN_SECONDS,
      __('Idle timeout must be at least 60 seconds.', 'ncdlabs-site-access-policies')
    );
    if (idle) {
      errors.idle_timeout = idle;
    }
  }

  return errors;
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
  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({});
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState('');
  const [detectedLoginPath, setDetectedLoginPath] = useState('/wp-login.php');
  const [ncdlabsMenuPref, setNcdlabsMenuPref] = useState(false);
  const [ncdlabsFolderExists, setNcdlabsFolderExists] = useState(false);
  const [ncdlabsFolderBaseline, setNcdlabsFolderBaseline] = useState(false);

  const selected = useMemo(() => recipes.find((m) => m.id === recipeId) || null, [recipes, recipeId]);
  const showLoginUrl = draftNeedsWordPressLogin(draft);
  const passkeysUnlocked = hasFeature('passkeys');
  const showMenuFolderQuestion = !ncdlabsFolderExists;
  const resolvedWhoOptions = useMemo<SetupAxisOption[]>(
    () =>
      whoOptions.length
        ? whoOptions
        : [
            { id: 'gate', label: __('Shared password', 'ncdlabs-site-access-policies'), available: true },
            { id: 'staff', label: __('Any logged-in user', 'ncdlabs-site-access-policies'), available: true },
            { id: 'users', label: __('Specific users', 'ncdlabs-site-access-policies'), available: true },
            { id: 'roles', label: __('Specific roles', 'ncdlabs-site-access-policies'), available: true },
            { id: 'custom', label: __('Custom (methods + authorization)', 'ncdlabs-site-access-policies'), available: true },
            { id: 'email_domain', label: __('Email domain', 'ncdlabs-site-access-policies'), available: false, edition: 'pro' },
            { id: 'access_groups', label: __('Access groups', 'ncdlabs-site-access-policies'), available: false, edition: 'pro' },
            { id: 'idp', label: __('Identity provider (SSO)', 'ncdlabs-site-access-policies'), available: false, edition: 'enterprise' },
          ],
    [whoOptions]
  );
  const lockedWhoEditions = resolvedWhoOptions
    .filter((opt) => opt.available === false)
    .map((opt) => opt.upgrade || opt.edition);

  useEffect(() => {
    api<{
      modes: SetupRecipe[];
      recipes?: SetupRecipe[];
      axes?: { who: SetupAxisOption[] };
      setup_mode?: string;
      ncdlabs_admin_menu?: boolean | { enabled?: boolean; folder_exists?: boolean };
    }>('/setup/modes')
      .then((r) => {
        setRecipes(r.recipes || r.modes);
        setWhoOptions(r.axes?.who || []);
        setLastSetupMode(r.setup_mode || '');
        const folder = r.ncdlabs_admin_menu;
        const pref =
          folder && typeof folder === 'object' ? Boolean(folder.enabled) : Boolean(folder);
        const exists =
          folder && typeof folder === 'object' ? Boolean(folder.folder_exists) : false;
        setNcdlabsMenuPref(pref);
        setNcdlabsFolderBaseline(pref);
        setNcdlabsFolderExists(exists);
        setDraft((d) => ({ ...d, ncdlabs_admin_menu: pref }));
      })
      .catch((e: Error) => setError(e.message));
  }, []);

  useEffect(() => {
    api<{ path?: string }>('/site-login-url')
      .then((res) => {
        const path = (res.path || '/wp-login.php').trim() || '/wp-login.php';
        setDetectedLoginPath(path);
        setDraft((d) => (d.login_url.trim() === '' ? { ...d, login_url: path } : d));
      })
      .catch(() => setDetectedLoginPath('/wp-login.php'));
  }, []);

  useEffect(() => {
    if (!showLoginUrl) return;
    setDraft((d) => (d.login_url.trim() === '' ? { ...d, login_url: detectedLoginPath } : d));
  }, [showLoginUrl, detectedLoginPath]);

  const clearFieldError = (key: string) => {
    setFieldErrors((prev) => (prev[key] ? { ...prev, [key]: '' } : prev));
  };

  const setField = <K extends keyof Draft>(key: K, value: Draft[K]) => {
    setDraft((d) => ({ ...d, [key]: value }));
    clearFieldError(String(key));
  };

  const toggleMethod = (method: string) => {
    if (method === 'passkey' && !hasFeature('passkeys')) {
      return;
    }
    setDraft((d) => {
      const has = d.auth_methods.includes(method);
      const next = has ? d.auth_methods.filter((m) => m !== method) : [...d.auth_methods, method];
      const auth_methods = next.length ? next : ['password'];
      const login_url =
        !has && method === 'wordpress_login' && d.login_url.trim() === ''
          ? detectedLoginPath
          : d.login_url;
      return { ...d, auth_methods, login_url };
    });
    clearFieldError('auth_methods');
  };

  const showAxes = selected && selected.id !== 'idp';
  const showSession = selected && selected.id !== 'idp' && !(draft.who === 'none' && draft.posture === 'observe');
  const summary = composeSummary(draft);

  const chooseRecipe = (recipe: SetupRecipe) => {
    if (!recipe.available) return;
    setRecipeId(recipe.id);
    setError('');
    setFieldErrors({});
    const next = draftFromRecipe(recipe);
    next.ncdlabs_admin_menu = ncdlabsMenuPref;
    setDraft(next);
    setPhase('configure');
  };

  const resetForm = () => {
    if (!selected) return;
    setError('');
    setFieldErrors({});
    const next = draftFromRecipe(selected);
    next.ncdlabs_admin_menu = draft.ncdlabs_admin_menu;
    setDraft(next);
  };

  const goConfirm = async () => {
    if (!recipeId) return;
    const nextErrors = validateSetupDraft(draft, {
      showLoginUrl,
      showSession: Boolean(showSession),
    });
    setFieldErrors(nextErrors);
    if (hasFieldErrors(nextErrors)) {
      setError('');
      focusFirstError(nextErrors, SETUP_FIELD_IDS);
      return;
    }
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
    const nextErrors = validateSetupDraft(draft, {
      showLoginUrl,
      showSession: Boolean(showSession),
    });
    setFieldErrors(nextErrors);
    if (hasFieldErrors(nextErrors)) {
      setError('');
      setPhase('configure');
      focusFirstError(nextErrors, SETUP_FIELD_IDS);
      return;
    }
    setBusy(true);
    setError('');
    try {
      await api('/setup/apply', {
        method: 'POST',
        body: JSON.stringify(draftPayload(recipeId, draft)),
      });
      // Full reload so WordPress rebuilds the left menu when the folder preference changed.
      if (draft.ncdlabs_admin_menu !== ncdlabsFolderBaseline) {
        const base = (window.wpapmAdmin?.adminUrl || '').replace(/\/?$/, '/');
        window.location.assign(`${base}admin.php?page=wpapm#/`);
        return;
      }
      setMsg(__('Setup applied successfully.', 'ncdlabs-site-access-policies'));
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

  return (
    <div className="wpapm-setup">
      <PageHeader
        title={__('Setup Assistant', 'ncdlabs-site-access-policies')}
        description={__('Choose how you want to protect this site. Everything can be changed later.', 'ncdlabs-site-access-policies')}
        secondaryActions={
          <Button variant="secondary" disabled={busy} onClick={() => void skip()}>
            {__('Skip for now', 'ncdlabs-site-access-policies')}
          </Button>
        }
      />

      <ol className="wpapm-wizard-steps" aria-label={__('Setup progress', 'ncdlabs-site-access-policies')}>
        {([
          { id: 'recipe', label: __('Choose Recipe', 'ncdlabs-site-access-policies') },
          { id: 'configure', label: __('Configure', 'ncdlabs-site-access-policies') },
          { id: 'confirm', label: __('Confirm', 'ncdlabs-site-access-policies') },
        ] as const).map(({ id, label }, idx, all) => {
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
              key={id}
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
        <Alert variant="danger" title={__('Setup error', 'ncdlabs-site-access-policies')} role="alert" onDismiss={() => setError('')}>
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
              <h2 className="wpapm-section-title">{__('How Should Access Work?', 'ncdlabs-site-access-policies')}</h2>
              <p className="wpapm-section-lead">
                {__('Pick a starting recipe. You can combine scope and access next.', 'ncdlabs-site-access-policies')}
              </p>
            </div>
          </div>
          <div className="wpapm-setup-grid">
            {recipes.map((recipe) => {
              const editionKey = recipe.upgrade || recipe.edition;
              const locked = !recipe.available;
              const last = lastSetupMode === recipe.id;
              const inner = (
                <>
                  <div className="wpapm-setup-card-top">
                    <strong>{recipe.label}</strong>
                    {recipe.edition !== 'free' ? (
                      locked ? (
                        <EditionBadge edition={editionKey} />
                      ) : (
                        <span className="wpapm-badge">{recipe.edition}</span>
                      )
                    ) : null}
                    {last ? <span className="wpapm-badge">{__('Last used', 'ncdlabs-site-access-policies')}</span> : null}
                  </div>
                  <p>{recipe.description}</p>
                  {locked ? (
                    <span className="wpapm-setup-upgrade">{__('Not in Free', 'ncdlabs-site-access-policies')}</span>
                  ) : (
                    <span className="wpapm-setup-cta">{__('Select', 'ncdlabs-site-access-policies')}</span>
                  )}
                </>
              );
              if (locked) {
                return (
                  <div
                    key={recipe.id}
                    className={`wpapm-setup-card disabled${last ? ' wpapm-setup-card--last' : ''}`}
                    aria-disabled="true"
                  >
                    {inner}
                  </div>
                );
              }
              return (
                <button
                  key={recipe.id}
                  type="button"
                  className={`wpapm-setup-card${last ? ' wpapm-setup-card--last' : ''}`}
                  onClick={() => chooseRecipe(recipe)}
                >
                  {inner}
                </button>
              );
            })}
          </div>
        </div>
      )}

      {phase === 'configure' && selected && (
        <form
          className="wpapm-panel"
          onSubmit={(e) => {
            e.preventDefault();
            void goConfirm();
          }}
          noValidate
        >
          <h2 className="wpapm-section-title">{selected.label}</h2>
          <p className="wpapm-section-lead">{selected.description}</p>
          {showAxes ? <p className="wpapm-section-lead">{summary}</p> : null}

          {selected.id === 'idp' ? (
            <p className="wpapm-field-hint">
              {__('SSO setup uses the Premium companion.', 'ncdlabs-site-access-policies')}{' '}
              <EditionBadge edition="enterprise" />
            </p>
          ) : null}

          {showAxes ? (
            <>
              <div className="wpapm-field">
                <label htmlFor="wpapm-scope-type">{__('Where should this apply?', 'ncdlabs-site-access-policies')}</label>
                <select
                  id="wpapm-scope-type"
                  value={draft.scope_type}
                  onChange={(e) => setField('scope_type', e.target.value)}
                >
                  <option value="entire_site">{__('Entire site', 'ncdlabs-site-access-policies')}</option>
                  <option value="hostname">{__('Domain name', 'ncdlabs-site-access-policies')}</option>
                  <option value="path">{__('Path', 'ncdlabs-site-access-policies')}</option>
                  <option value="hostname_path">{__('Domain name + path', 'ncdlabs-site-access-policies')}</option>
                </select>
              </div>
              {draft.scope_type !== 'entire_site' ? (
                <div className={fieldClassName(fieldErrors.scope_value)}>
                  <label htmlFor="wpapm-scope-value">{__('Scope value', 'ncdlabs-site-access-policies')}</label>
                  <input
                    id="wpapm-scope-value"
                    value={draft.scope_value}
                    onChange={(e) => setField('scope_value', e.target.value)}
                    placeholder={draft.scope_type === 'path' ? '/private/*' : 'staging.example.com'}
                    aria-invalid={Boolean(fieldErrors.scope_value)}
                    aria-describedby={fieldErrors.scope_value ? 'wpapm-scope-value-error' : undefined}
                  />
                  <FieldError id="wpapm-scope-value-error">{fieldErrors.scope_value}</FieldError>
                </div>
              ) : null}

              <div className="wpapm-field">
                <label htmlFor="wpapm-who">{__('Who can get in?', 'ncdlabs-site-access-policies')}</label>
                <select
                  id="wpapm-who"
                  value={draft.who === 'none' ? 'none' : draft.who}
                  onChange={(e) => {
                    const who = e.target.value;
                    setFieldErrors({});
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
                    <option value="none">{__('Observe only (no gate)', 'ncdlabs-site-access-policies')}</option>
                  ) : null}
                  {resolvedWhoOptions.map((opt) => (
                    <option key={opt.id} value={opt.id} disabled={opt.available === false}>
                      {opt.label}
                      {opt.available === false
                        ? ` (Premium: ${opt.upgrade || opt.edition})`
                        : ''}
                    </option>
                  ))}
                </select>
                {lockedWhoEditions.length > 0 ? (
                  <p className="wpapm-field-hint">
                    {__('Some access styles need Premium.', 'ncdlabs-site-access-policies')}{' '}
                    <LockedEditionPills editions={lockedWhoEditions} />
                  </p>
                ) : null}
              </div>

              <div className="wpapm-field">
                <label htmlFor="wpapm-posture">{__('How hard should it gate?', 'ncdlabs-site-access-policies')}</label>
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
                  <option value="enforce">{__('Enforce now', 'ncdlabs-site-access-policies')}</option>
                  <option value="observe">{__('Observe only', 'ncdlabs-site-access-policies')}</option>
                  <option value="lockdown">{__('Lockdown unmatched traffic', 'ncdlabs-site-access-policies')}</option>
                </select>
              </div>
            </>
          ) : null}

          {draft.who === 'custom' ? (
            <>
              <fieldset
                id="wpapm-setup-auth-methods"
                className={fieldClassName(fieldErrors.auth_methods)}
                aria-invalid={Boolean(fieldErrors.auth_methods)}
              >
                <legend>{__('Sign-in methods', 'ncdlabs-site-access-policies')}</legend>
                <div className="wpapm-checkbox-stack">
                  {(['password', 'passkey', 'wordpress_login'] as const).map((m) => {
                    const available = m !== 'passkey' || passkeysUnlocked;
                    if (m === 'passkey') {
                      return (
                        <GatedCheckbox
                          key={m}
                          available={available}
                          feature="passkeys"
                          checked={draft.auth_methods.includes(m)}
                          onChange={() => toggleMethod(m)}
                        >
                          {__('Passkey', 'ncdlabs-site-access-policies')}
                        </GatedCheckbox>
                      );
                    }
                    return (
                      <label key={m} className="wpapm-checkbox">
                        <input
                          type="checkbox"
                          checked={draft.auth_methods.includes(m)}
                          onChange={() => toggleMethod(m)}
                        />
                        {m.replace('_', ' ')}
                      </label>
                    );
                  })}
                </div>
                <FieldError id="wpapm-setup-auth-methods-error">{fieldErrors.auth_methods}</FieldError>
              </fieldset>
              <div className="wpapm-field">
                <label htmlFor="wpapm-auth-mode">{__('Combination', 'ncdlabs-site-access-policies')}</label>
                <select
                  id="wpapm-auth-mode"
                  value={draft.auth_mode}
                  onChange={(e) => setField('auth_mode', e.target.value)}
                >
                  <option value="any">{__('Any selected method', 'ncdlabs-site-access-policies')}</option>
                  <option value="all">{__('All selected methods', 'ncdlabs-site-access-policies')}</option>
                  <option value="one">{__('One selected method', 'ncdlabs-site-access-policies')}</option>
                </select>
              </div>
              <div className="wpapm-field">
                <label htmlFor="wpapm-authz-mode">{__('Who may access after sign-in', 'ncdlabs-site-access-policies')}</label>
                <select
                  id="wpapm-authz-mode"
                  value={draft.authz_mode}
                  onChange={(e) => setField('authz_mode', e.target.value)}
                >
                  <option value="allow_all">{__('Anyone who signs in', 'ncdlabs-site-access-policies')}</option>
                  <option value="any_logged_in">{__('Any logged-in WordPress user', 'ncdlabs-site-access-policies')}</option>
                  <option value="default_deny">{__('Only selected roles / users', 'ncdlabs-site-access-policies')}</option>
                </select>
              </div>
            </>
          ) : null}

          {draft.who === 'gate' ? (
            <>
              <div className={fieldClassName(fieldErrors.password)}>
                <label htmlFor="wpapm-setup-password">
                  {__('Vault password', 'ncdlabs-site-access-policies')} <span className="wpapm-field__optional">{__('(optional)', 'ncdlabs-site-access-policies')}</span>
                </label>
                <PasswordInput
                  id="wpapm-setup-password"
                  autoComplete="new-password"
                  value={draft.password}
                  onChange={(e) => setField('password', e.target.value)}
                  placeholder={__('At least 8 characters', 'ncdlabs-site-access-policies')}
                  aria-invalid={Boolean(fieldErrors.password)}
                  aria-describedby={fieldErrors.password ? 'wpapm-setup-password-error' : undefined}
                />
                <FieldError id="wpapm-setup-password-error">{fieldErrors.password}</FieldError>
                <p className="wpapm-field-hint">
                  Saved to the Passwords vault and assigned to this setup policy. Leave blank to assign later
                  from Passwords or the policy editor.
                </p>
              </div>
              <div className="wpapm-checkbox-stack">
                <GatedCheckbox
                  available={passkeysUnlocked}
                  feature="passkeys"
                  checked={draft.include_passkey}
                  onChange={() => setField('include_passkey', !draft.include_passkey)}
                >
                  {__('Also allow passkeys', 'ncdlabs-site-access-policies')}
                </GatedCheckbox>
              </div>
            </>
          ) : null}

          {draft.who === 'roles' || (draft.who === 'custom' && draft.authz_mode === 'default_deny') ? (
            <RoleMultiSelect
              id="wpapm-roles"
              label={__('Roles to authorize', 'ncdlabs-site-access-policies')}
              value={draft.roles}
              onChange={(roles) => setField('roles', roles)}
              validationError={fieldErrors.roles}
            />
          ) : null}

          {draft.who === 'users' || (draft.who === 'custom' && draft.authz_mode === 'default_deny') ? (
            <UserMultiSelect
              id="wpapm-user-ids"
              label={__('Users to authorize', 'ncdlabs-site-access-policies')}
              value={draft.user_ids}
              onChange={(ids) => setField('user_ids', ids)}
              validationError={fieldErrors.user_ids}
              hint={
                window.wpapmAdmin?.user?.id
                  ? `Defaults to your account (${window.wpapmAdmin?.user?.name || `user ${window.wpapmAdmin?.user?.id}`}).`
                  : undefined
              }
            />
          ) : null}

          {draft.who === 'email_domain' ? (
            <>
              <div className={fieldClassName(fieldErrors.email_domain)}>
                <label htmlFor="wpapm-email-domain">{__('Company email domain', 'ncdlabs-site-access-policies')}</label>
                <input
                  id="wpapm-email-domain"
                  value={draft.email_domain}
                  onChange={(e) => setField('email_domain', e.target.value)}
                  placeholder={__('example.com', 'ncdlabs-site-access-policies')}
                  aria-invalid={Boolean(fieldErrors.email_domain)}
                  aria-describedby={fieldErrors.email_domain ? 'wpapm-email-domain-error' : undefined}
                />
                <FieldError id="wpapm-email-domain-error">{fieldErrors.email_domain}</FieldError>
              </div>
              <div className="wpapm-field">
                <label htmlFor="wpapm-email-mode">{__('Domain mode', 'ncdlabs-site-access-policies')}</label>
                <select
                  id="wpapm-email-mode"
                  value={draft.email_mode}
                  onChange={(e) => setField('email_mode', e.target.value)}
                >
                  <option value="existing_only">{__('Existing WordPress users only', 'ncdlabs-site-access-policies')}</option>
                  <option value="create">{__('Allow and create WordPress users', 'ncdlabs-site-access-policies')}</option>
                </select>
              </div>
            </>
          ) : null}

          {draft.who === 'access_groups' ? (
            <div className={fieldClassName(fieldErrors.group_name)}>
              <label htmlFor="wpapm-group-name">{__('Access Group name', 'ncdlabs-site-access-policies')}</label>
              <input
                id="wpapm-group-name"
                value={draft.group_name}
                onChange={(e) => setField('group_name', e.target.value)}
                aria-invalid={Boolean(fieldErrors.group_name)}
                aria-describedby={fieldErrors.group_name ? 'wpapm-group-name-error' : undefined}
              />
              <FieldError id="wpapm-group-name-error">{fieldErrors.group_name}</FieldError>
            </div>
          ) : null}

          {showLoginUrl ? (
            <div className={fieldClassName(fieldErrors.login_url)}>
              <label htmlFor="wpapm-setup-login-url">
                {__('WordPress login page', 'ncdlabs-site-access-policies')}
              </label>
              <input
                id="wpapm-setup-login-url"
                value={draft.login_url}
                onChange={(e) => setField('login_url', e.target.value)}
                placeholder={detectedLoginPath}
                autoComplete="off"
                aria-invalid={Boolean(fieldErrors.login_url)}
                aria-describedby={fieldErrors.login_url ? 'wpapm-setup-login-url-error' : undefined}
              />
              <FieldError id="wpapm-setup-login-url-error">{fieldErrors.login_url}</FieldError>
              <p className="wpapm-field-hint">
                {__(
                  'Detected from this site. Confirm or enter the login address to whitelist so visitors can sign in without a redirect loop.',
                  'ncdlabs-site-access-policies'
                )}
              </p>
              {draft.login_url.trim() !== '' && draft.login_url.trim() !== detectedLoginPath ? (
                <p className="wpapm-field-hint">
                  {__('Detected address:', 'ncdlabs-site-access-policies')} {detectedLoginPath}{' '}
                  <Button variant="secondary" onClick={() => setField('login_url', detectedLoginPath)}>
                    {__('Use detected', 'ncdlabs-site-access-policies')}
                  </Button>
                </p>
              ) : null}
            </div>
          ) : null}

          {showSession ? (
            <div className="wpapm-field-row">
              <div className={fieldClassName(fieldErrors.session_duration, 'wpapm-field--narrow')}>
                <label htmlFor="wpapm-session">{__('Session duration (seconds)', 'ncdlabs-site-access-policies')}</label>
                <input
                  id="wpapm-session"
                  type="number"
                  min={SESSION_DURATION_MIN_SECONDS}
                  step={60}
                  value={draft.session_duration}
                  onChange={(e) => setField('session_duration', Number(e.target.value))}
                  aria-invalid={Boolean(fieldErrors.session_duration)}
                  aria-describedby={fieldErrors.session_duration ? 'wpapm-session-error' : undefined}
                />
                <FieldError id="wpapm-session-error">{fieldErrors.session_duration}</FieldError>
              </div>
              <div className={fieldClassName(fieldErrors.idle_timeout, 'wpapm-field--narrow')}>
                <label htmlFor="wpapm-idle">{__('Idle timeout (seconds)', 'ncdlabs-site-access-policies')}</label>
                <input
                  id="wpapm-idle"
                  type="number"
                  min={IDLE_TIMEOUT_MIN_SECONDS}
                  step={60}
                  value={draft.idle_timeout}
                  onChange={(e) => setField('idle_timeout', Number(e.target.value))}
                  aria-invalid={Boolean(fieldErrors.idle_timeout)}
                  aria-describedby={fieldErrors.idle_timeout ? 'wpapm-idle-error' : undefined}
                />
                <FieldError id="wpapm-idle-error">{fieldErrors.idle_timeout}</FieldError>
              </div>
            </div>
          ) : null}

          <div className="wpapm-actions wpapm-actions--form">
            <Button variant="danger" className="wpapm-actions__destructive" disabled={busy} onClick={resetForm}>
              {__('Reset form', 'ncdlabs-site-access-policies')}
            </Button>
            <Button variant="secondary" onClick={() => setPhase('pick')}>
              {__('Back', 'ncdlabs-site-access-policies')}
            </Button>
            <Button type="submit" loading={busy}>
              {__('Review changes', 'ncdlabs-site-access-policies')}
            </Button>
          </div>
        </form>
      )}

      {phase === 'confirm' && selected && (
        <div className="wpapm-panel">
          <h2 className="wpapm-section-title">Confirm Setup — {composedLabel || selected.label}</h2>
          <p className="wpapm-section-lead">{note}</p>
          <ul className="wpapm-setup-actions">
            {actions.map((action, idx) => (
              <li key={`${action.type}-${idx}`}>
                <strong>✓</strong> {action.summary}
                {action.detail ? <div className="wpapm-field-hint">{action.detail}</div> : null}
              </li>
            ))}
          </ul>
          {showMenuFolderQuestion ? (
            <fieldset className="wpapm-field">
              <legend>{__('WordPress admin menu', 'ncdlabs-site-access-policies')}</legend>
              <div className="wpapm-checkbox-stack">
                <label className="wpapm-checkbox">
                  <input
                    type="checkbox"
                    checked={draft.ncdlabs_admin_menu}
                    onChange={(e) => {
                      const checked = e.target.checked;
                      setNcdlabsMenuPref(checked);
                      setField('ncdlabs_admin_menu', checked);
                    }}
                  />
                  {__('Create an ncdLabs folder and place this plugin inside it', 'ncdlabs-site-access-policies')}
                </label>
              </div>
              <p className="wpapm-field-hint">
                {__(
                  'Keeps ncdLabs plugins together in the WordPress sidebar. Saved when you apply setup; the admin screen reloads so the menu updates right away. You can change this later under System → Settings.',
                  'ncdlabs-site-access-policies'
                )}
              </p>
            </fieldset>
          ) : (
            <p className="wpapm-field-hint">
              {__(
                'Another ncdLabs plugin already created the shared admin menu folder — Access Policies will nest under it automatically.',
                'ncdlabs-site-access-policies'
              )}
            </p>
          )}
          <div className="wpapm-actions wpapm-actions--end">
            <Button variant="secondary" onClick={() => setPhase('configure')}>
              {__('Back', 'ncdlabs-site-access-policies')}
            </Button>
            <Button loading={busy} disabled={!selected.available} onClick={() => void apply()}>
              {__('Apply setup', 'ncdlabs-site-access-policies')}
            </Button>
          </div>
          <p className="wpapm-field-hint">
            Prefer fine-tuning later? <Link to="/policies">{__('Open Policies', 'ncdlabs-site-access-policies')}</Link> after apply.
          </p>
        </div>
      )}
    </div>
  );
}
