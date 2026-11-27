import { useEffect, useMemo, useRef, useState, type CSSProperties } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { api } from '../lib/api';
import { HelpTooltip } from '../components/feedback/HelpTooltip';
import { Alert } from '../components/feedback/Alert';
import { PepperGuide } from '../components/Pepper';
import { PageHeader } from '../components/layout/PageHeader';
import { Button } from '../components/ui/Button';
import { UserMultiSelect } from '../components/ui/UserMultiSelect';
import { RoleMultiSelect } from '../components/ui/RoleMultiSelect';
import { PasswordInput } from '../components/ui/PasswordInput';
import { AuthzTreeEditor } from '../components/AuthzTreeEditor';
import { hasFeature } from '../lib/features';
import { GatedCheckbox } from '../components/ui/EditionBadge';
import { FieldError } from '../components/ui/FieldError';
import {
  fieldClassName,
  focusFirstError,
  hasFieldErrors,
  IDLE_TIMEOUT_MIN_SECONDS,
  loginUrlError,
  minNumberError,
  passwordError,
  POLICY_SESSION_MIN_SECONDS,
  policyScopeError,
  requiredText,
  type FieldErrors,
} from '../lib/formValidation';
import {
  type AuthzNode,
  authzPayload,
  fromLegacySimple,
  isSimpleCompatible,
  pred,
  summarizeAuthz,
} from '../lib/authzTree';
import { __ } from '../lib/i18n';

function parseIdList(values: Array<number | string> | undefined): number[] {
  return [...new Set((values || []).map((v) => Number(v)).filter((n) => Number.isInteger(n) && n > 0))];
}

function extractUserIdsFromTree(node: AuthzNode): number[] {
  if (node.op === 'pred') {
    if (node.type !== 'user_ids') return [];
    return parseIdList((node.params?.ids as Array<number | string>) || []);
  }
  return [...new Set(node.children.flatMap(extractUserIdsFromTree))];
}

function extractRolesFromTree(node: AuthzNode): string[] {
  if (node.op === 'pred') {
    if (node.type !== 'roles') return [];
    return [...new Set((((node.params?.roles as string[]) || []).map((r) => String(r).trim()).filter(Boolean)))];
  }
  return [...new Set(node.children.flatMap(extractRolesFromTree))];
}

function extractCapabilitiesFromTree(node: AuthzNode): string[] {
  if (node.op === 'pred') {
    if (node.type !== 'capabilities') return [];
    return [...new Set((((node.params?.capabilities as string[]) || []).map((c) => String(c).trim()).filter(Boolean)))];
  }
  return [...new Set(node.children.flatMap(extractCapabilitiesFromTree))];
}

const steps = [
  { id: 'select-scope', label: __('Select scope', 'ncdlabs-site-access-policies') },
  { id: 'configure-scope', label: __('Configure scope', 'ncdlabs-site-access-policies') },
  { id: 'authentication', label: __('Authentication', 'ncdlabs-site-access-policies') },
  { id: 'authorization', label: __('Authorization', 'ncdlabs-site-access-policies') },
  { id: 'session', label: __('Session', 'ncdlabs-site-access-policies') },
  { id: 'behavior', label: __('Behavior', 'ncdlabs-site-access-policies') },
  { id: 'review', label: __('Review', 'ncdlabs-site-access-policies') },
  { id: 'test-activate', label: __('Test & activate', 'ncdlabs-site-access-policies') },
] as const;

const scopeTypes = [
  { value: 'entire_site', label: __('Entire site', 'ncdlabs-site-access-policies') },
  { value: 'exact_hostname', label: __('Exact domain name', 'ncdlabs-site-access-policies') },
  { value: 'wildcard_hostname', label: __('Wildcard domain name', 'ncdlabs-site-access-policies') },
  { value: 'exact_path', label: __('Exact path', 'ncdlabs-site-access-policies') },
  { value: 'wildcard_path', label: __('Wildcard path', 'ncdlabs-site-access-policies') },
  { value: 'hostname_and_path', label: __('Domain name and path', 'ncdlabs-site-access-policies') },
] as const;

type Policy = {
  name?: string;
  status?: string;
  observe_only?: boolean;
  scope_type?: string;
  scope_value?: string;
  auth_methods?: string[];
  auth_mode?: string;
  password_id?: number | null;
  authz?: {
    mode?: string;
    version?: number;
    tree?: AuthzNode;
    roles?: string[];
    capabilities?: string[];
    users?: Array<number | string>;
  };
  behavior?: {
    session_duration?: number;
    idle_timeout?: number;
    login_url?: string;
  };
  starts_at?: string | null;
  ends_at?: string | null;
};

type VaultPassword = {
  id: number;
  name: string;
  status: string;
};

export function PolicyWizardPage() {
  const { id } = useParams();
  const navigate = useNavigate();
  const editing = Boolean(id && id !== 'new');
  const [step, setStep] = useState(0);
  const [name, setName] = useState<string>(__('Staging protection', 'ncdlabs-site-access-policies'));
  const [scopeType, setScopeType] = useState('entire_site');
  const [scopeValue, setScopeValue] = useState('');
  const [methods, setMethods] = useState<string[]>(['password']);
  const [publicAccess, setPublicAccess] = useState(false);
  const priorAuthzRef = useRef<{
    authzMode: string;
    authzTree: AuthzNode;
    authzAdvanced: boolean;
    roles: string[];
    capabilities: string;
    users: number[];
    whoMatch: 'any' | 'all';
  } | null>(null);
  const [authMode, setAuthMode] = useState('any');
  const [passwordId, setPasswordId] = useState<number | null>(null);
  const [vaultPasswords, setVaultPasswords] = useState<VaultPassword[]>([]);
  const [newPasswordName, setNewPasswordName] = useState<string>(__('Policy password', 'ncdlabs-site-access-policies'));
  const [newPasswordValue, setNewPasswordValue] = useState('');
  const [creatingPassword, setCreatingPassword] = useState(false);
  const [authzMode, setAuthzMode] = useState('selected');
  const [whoMatch, setWhoMatch] = useState<'any' | 'all'>('any');
  const [authzAdvanced, setAuthzAdvanced] = useState(false);
  const [authzTree, setAuthzTree] = useState<AuthzNode>(pred('roles', { roles: ['administrator'] }));
  const [roles, setRoles] = useState<string[]>(['administrator']);
  const [capabilities, setCapabilities] = useState('');
  const [users, setUsers] = useState<number[]>([]);
  const [policyUi, setPolicyUi] = useState<'simple' | 'advanced'>('simple');
  const [sessionDuration, setSessionDuration] = useState(86400);
  const [idleTimeout, setIdleTimeout] = useState(3600);
  const [loginUrl, setLoginUrl] = useState('');
  const [detectedLoginPath, setDetectedLoginPath] = useState('/wp-login.php');
  const [observeOnly, setObserveOnly] = useState(false);
  const [status, setStatus] = useState('enabled');
  const [startsAt, setStartsAt] = useState('');
  const [endsAt, setEndsAt] = useState('');
  const [examples, setExamples] = useState<string[]>([]);
  const [errors, setErrors] = useState<string[]>([]);
  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({});
  const [sim, setSim] = useState<Record<string, unknown> | null>(null);
  const [message, setMessage] = useState('');
  const [messageOk, setMessageOk] = useState(false);

  const rebuildSimpleTree = (
    mode: string,
    match: 'any' | 'all',
    roleList: string[],
    capStr: string,
    userIds: number[]
  ) =>
    fromLegacySimple({
      mode: mode === 'any_logged_in' || mode === 'allow_all' ? mode : 'default_deny',
      roles: roleList,
      capabilities: capStr.split(',').map((c) => c.trim()).filter(Boolean),
      users: userIds,
      match,
    });

  const applyPolicy = (policy: Policy) => {
    setName(policy.name || '');
    setScopeType(policy.scope_type || 'entire_site');
    setScopeValue(policy.scope_value || '');
    const loadedMethods = policy.auth_methods || [];
    setMethods(loadedMethods);
    const loadedMode = policy.authz?.mode || 'default_deny';
    const treeIsAllowAll = policy.authz?.tree?.op === 'pred' && policy.authz?.tree?.type === 'allow_all';
    setPublicAccess(loadedMethods.length === 0 && (loadedMode === 'allow_all' || treeIsAllowAll));
    setAuthMode(policy.auth_mode === 'all' ? 'all' : 'any');
    setPasswordId(policy.password_id && policy.password_id > 0 ? policy.password_id : null);
    const mode = policy.authz?.mode || 'default_deny';
    setAuthzMode(mode === 'any_logged_in' || mode === 'allow_all' ? mode : 'selected');
    const loadedRoles = [...new Set((policy.authz?.roles || []).map((r) => String(r).trim()).filter(Boolean))];
    const treeRoles = policy.authz?.tree ? extractRolesFromTree(policy.authz.tree) : [];
    setRoles(loadedRoles.length ? loadedRoles : treeRoles);
    const loadedCaps = [...new Set((policy.authz?.capabilities || []).map((c) => String(c).trim()).filter(Boolean))];
    const treeCaps = policy.authz?.tree ? extractCapabilitiesFromTree(policy.authz.tree) : [];
    setCapabilities((loadedCaps.length ? loadedCaps : treeCaps).join(', '));
    const loadedUsers = parseIdList(policy.authz?.users);
    const treeUsers = policy.authz?.tree ? extractUserIdsFromTree(policy.authz.tree) : [];
    setUsers(loadedUsers.length ? loadedUsers : treeUsers);
    if (policy.authz?.tree) {
      setAuthzTree(policy.authz.tree);
      const needsAdvanced = !isSimpleCompatible(policy.authz.tree);
      setAuthzAdvanced(policyUi === 'advanced' || needsAdvanced);
      if (policy.authz.tree.op === 'and') setWhoMatch('all');
      if (policy.authz.tree.op === 'or') setWhoMatch('any');
    } else {
      setAuthzTree(
        rebuildSimpleTree(
          mode === 'any_logged_in' || mode === 'allow_all' ? mode : 'selected',
          'any',
          loadedRoles,
          (loadedCaps.length ? loadedCaps : []).join(', '),
          loadedUsers
        )
      );
      setAuthzAdvanced(false);
    }
    setSessionDuration(policy.behavior?.session_duration ?? 86400);
    setIdleTimeout(policy.behavior?.idle_timeout ?? 3600);
    const storedLogin = (policy.behavior?.login_url || '').trim();
    const policyMethods = policy.auth_methods || [];
    setLoginUrl(
      storedLogin ||
        (policyMethods.includes('wordpress_login') ? detectedLoginPath : '')
    );
    setObserveOnly(policy.observe_only ?? policy.status === 'observe-only');
    setStatus(policy.status || 'draft');
    setStartsAt(policy.starts_at || '');
    setEndsAt(policy.ends_at || '');
    setExamples([]);
    setErrors([]);
    setFieldErrors({});
    setSim(null);
    setMessage('');
    setMessageOk(false);
  };

  useEffect(() => {
    api<{ policy_ui?: string }>('/settings')
      .then((s) => setPolicyUi(s.policy_ui === 'advanced' ? 'advanced' : 'simple'))
      .catch(() => {
      setPolicyUi('simple');
    });
  }, []);

  useEffect(() => {
    api<{ path?: string; url?: string }>('/site-login-url')
      .then((res) => {
        const path = (res.path || '/wp-login.php').trim() || '/wp-login.php';
        setDetectedLoginPath(path);
        setLoginUrl((current) => (current.trim() === '' ? path : current));
      })
      .catch(() => {
        setDetectedLoginPath('/wp-login.php');
      });
  }, []);

  useEffect(() => {
    if (!methods.includes('wordpress_login')) return;
    setLoginUrl((current) => (current.trim() === '' ? detectedLoginPath : current));
  }, [methods, detectedLoginPath]);

  useEffect(() => {
    api<VaultPassword[]>('/passwords')
      .then((rows) => setVaultPasswords(rows.filter((r) => r.status === 'enabled')))
      .catch(() => setVaultPasswords([]));
  }, []);

  useEffect(() => {
    if (!editing || !id) return;

    api<Policy>(`/policies/${id}`)
      .then((policy) => applyPolicy(policy))
      .catch((e: Error) => {
        setMessageOk(false);
        setMessage(e.message);
      });
    // applyPolicy closes over current setters; reload only when the route id changes.
    // eslint-disable-next-line react-hooks/exhaustive-deps -- intentional edit-id load
  }, [editing, id]);

  const methodAvailable = (m: string) => {
    if (m === 'idp') return hasFeature('identity_providers');
    if (m === 'passkey') return hasFeature('passkeys');
    return true;
  };

  const payload = useMemo(() => {
    const effectiveTree = publicAccess
      ? pred('allow_all')
      : authzAdvanced
      ? authzTree
      : rebuildSimpleTree(authzMode, whoMatch, roles, capabilities, users);
    const effectiveMethods = publicAccess ? [] : methods.filter((m) => methodAvailable(m));
    return {
      name,
      status,
      observe_only: observeOnly,
      scope_type: scopeType,
      scope_value: scopeValue,
      auth_methods: effectiveMethods,
      auth_mode: authMode,
      password_id: publicAccess ? null : methods.includes('password') ? passwordId : null,
      authz: authzPayload(
        effectiveTree,
        publicAccess ? 'allow_all' : authzMode === 'any_logged_in' ? 'any_logged_in' : authzMode === 'allow_all' ? 'allow_all' : 'default_deny'
      ),
      behavior: {
        session_duration: sessionDuration,
        idle_timeout: idleTimeout,
        default_action: 'allow',
        ...(methods.includes('wordpress_login')
          ? { login_url: (loginUrl.trim() || detectedLoginPath).trim() }
          : {}),
      },
      starts_at: startsAt || null,
      ends_at: endsAt || null,
    };
  }, [
    name,
    status,
    startsAt,
    endsAt,
    observeOnly,
    scopeType,
    scopeValue,
    methods,
    authMode,
    passwordId,
    authzMode,
    whoMatch,
    authzAdvanced,
    authzTree,
    roles,
    capabilities,
    users,
    sessionDuration,
    idleTimeout,
    loginUrl,
    detectedLoginPath,
    publicAccess,
  ]);

  const validateScope = async () => {
    const res = await api<{ errors: string[]; examples: string[] }>('/scope/validate', {
      method: 'POST',
      body: JSON.stringify({ scope_type: scopeType, scope_value: scopeValue }),
    });
    setErrors(res.errors);
    setExamples(res.examples);
    return res.errors.length === 0;
  };

  const toggleMethod = (m: string) => {
    if (!methodAvailable(m)) return;
    setMethods((prev) => {
      const next = prev.includes(m) ? prev.filter((x) => x !== m) : [...prev, m];
      if (!prev.includes(m) && m === 'wordpress_login') {
        setLoginUrl((current) => (current.trim() === '' ? detectedLoginPath : current));
      }
      return next;
    });
    clearFieldError('methods');
  };

  const createVaultPassword = async () => {
    const pw = passwordError(newPasswordValue, true);
    const nameErr = requiredText(newPasswordName, __('Enter a password name.', 'ncdlabs-site-access-policies'));
    const next: FieldErrors = {};
    if (nameErr) next.new_password_name = nameErr;
    if (pw) next.new_password = pw;
    setFieldErrors((prev) => ({ ...prev, ...next, new_password: next.new_password || '', new_password_name: next.new_password_name || '' }));
    if (hasFieldErrors(next)) {
      focusFirstError(next, { new_password: 'wpapm-policy-password-new-value', new_password_name: 'wpapm-policy-password-new-name' });
      return;
    }
    setCreatingPassword(true);
    try {
      const body: Record<string, unknown> = {
        name: newPasswordName || __('Policy password', 'ncdlabs-site-access-policies'),
        password: newPasswordValue,
      };
      if (editing && id) {
        body.policy_ids = [Number(id)];
      }
      const created = await api<VaultPassword>('/passwords', {
        method: 'POST',
        body: JSON.stringify(body),
      });
      setVaultPasswords((prev) => {
        const next = prev.filter((p) => p.id !== created.id);
        return [{ id: created.id, name: created.name, status: created.status || 'enabled' }, ...next];
      });
      setPasswordId(created.id);
      setNewPasswordValue('');
      setMessageOk(true);
      setMessage('Password saved to the vault and selected for this policy.');
    } catch (e) {
      setMessageOk(false);
      setMessage((e as Error).message);
    } finally {
      setCreatingPassword(false);
    }
  };

  const save = async (statusOverride?: string) => {
    const nextErrors = validatePolicyStep(1);
    Object.assign(nextErrors, validatePolicyStep(2), validatePolicyStep(3), validatePolicyStep(4), validatePolicyStep(5));
    setFieldErrors(nextErrors);
    if (hasFieldErrors(nextErrors)) {
      setMessageOk(false);
      setMessage(__('Fix the highlighted fields before saving.', 'ncdlabs-site-access-policies'));
      const firstStep = [1, 2, 3, 4, 5].find((s) => hasFieldErrors(validatePolicyStep(s)));
      if (firstStep !== undefined) setStep(firstStep);
      return;
    }
    try {
      const body = { ...payload, status: statusOverride ?? status };
      if (editing) {
        await api(`/policies/${id}`, { method: 'PUT', body: JSON.stringify(body) });
      } else {
        await api('/policies', { method: 'POST', body: JSON.stringify(body) });
      }
      setMessageOk(true);
      setMessage('Everything looks good. Your policy is ready to activate.');
      navigate('/policies');
    } catch (e) {
      setMessageOk(false);
      setMessage((e as Error).message);
    }
  };

  const runSim = async () => {
    const result = await api<Record<string, unknown>>('/simulate', {
      method: 'POST',
      body: JSON.stringify({
        hostname: window.location.hostname,
        path: '/',
        authentication_method: methods[0] || '',
        wordpress_user: window.wpapmAdmin?.user?.id ?? 0,
      }),
    });
    setSim(result);
  };

  const applyCreateDefaults = () => {
    setStep(0);
    setName(__('Staging protection', 'ncdlabs-site-access-policies'));
    setScopeType('entire_site');
    setScopeValue('');
    setMethods(['password']);
    setPublicAccess(false);
    setAuthMode('any');
    setPasswordId(null);
    setNewPasswordName(__('Policy password', 'ncdlabs-site-access-policies'));
    setNewPasswordValue('');
    setAuthzMode('allow_all');
    setWhoMatch('any');
    setAuthzAdvanced(false);
    setAuthzTree(pred('allow_all'));
    setRoles(['administrator']);
    setCapabilities('');
    setUsers([]);
    setSessionDuration(86400);
    setIdleTimeout(3600);
    setObserveOnly(false);
    setStatus('enabled');
    setExamples([]);
    setErrors([]);
    setFieldErrors({});
    setSim(null);
    setMessage('');
    setMessageOk(false);
  };

  const POLICY_FIELD_IDS: Record<string, string> = {
    name: 'wpapm-policy-name',
    scope_value: 'wpapm-policy-scope-value',
    methods: 'wpapm-policy-methods',
    new_password: 'wpapm-policy-password-new-value',
    login_url: 'wpapm-policy-login-url',
    roles: 'wpapm-policy-roles',
    users: 'wpapm-policy-users',
    session_duration: 'wpapm-policy-session',
    idle_timeout: 'wpapm-policy-idle',
    starts_at: 'wpapm-policy-starts',
    ends_at: 'wpapm-policy-ends',
  };

  const clearFieldError = (key: string) => {
    setFieldErrors((prev) => (prev[key] ? { ...prev, [key]: '' } : prev));
  };

  const validatePolicyStep = (current: number): FieldErrors => {
    const next: FieldErrors = {};
    if (current === 1) {
      const nameErr = requiredText(name, __('Enter a policy name.', 'ncdlabs-site-access-policies'));
      if (nameErr) next.name = nameErr;
      const scopeErr = policyScopeError(scopeType, scopeValue);
      if (scopeErr) next.scope_value = scopeErr;
    }
    if (current === 2) {
      if (!publicAccess) {
        const available = methods.filter((m) => methodAvailable(m));
        if (available.length === 0) {
          next.methods = __('Select at least one sign-in method.', 'ncdlabs-site-access-policies');
        }
      }
      if (!publicAccess && newPasswordValue !== '') {
        const pw = passwordError(newPasswordValue, true);
        if (pw) {
          next.new_password = pw;
        } else {
          next.new_password = __(
            'Create the vault password before continuing, or clear the field.',
            'ncdlabs-site-access-policies'
          );
        }
      }
      if (methods.includes('wordpress_login')) {
        const login = loginUrlError(loginUrl);
        if (login) next.login_url = login;
      }
    }
    if (current === 3 && !publicAccess && !authzAdvanced && authzMode === 'selected') {
      const caps = capabilities.split(',').map((c) => c.trim()).filter(Boolean);
      if (roles.length === 0 && caps.length === 0 && users.length === 0) {
        next.roles = __('Select at least one role, capability, or user.', 'ncdlabs-site-access-policies');
        next.users = __('Select at least one role, capability, or user.', 'ncdlabs-site-access-policies');
      }
    }
    if (current === 4) {
      const session = minNumberError(
        sessionDuration,
        POLICY_SESSION_MIN_SECONDS,
        __('Session duration must be at least 60 seconds.', 'ncdlabs-site-access-policies')
      );
      if (session) next.session_duration = session;
      const idle = minNumberError(
        idleTimeout,
        IDLE_TIMEOUT_MIN_SECONDS,
        __('Idle timeout must be at least 60 seconds.', 'ncdlabs-site-access-policies')
      );
      if (idle) next.idle_timeout = idle;
    }
    if (current === 5) {
      if (status === 'scheduled' && startsAt.trim() === '' && endsAt.trim() === '') {
        next.starts_at = __('Scheduled policies require a start and/or end time.', 'ncdlabs-site-access-policies');
        next.ends_at = __('Scheduled policies require a start and/or end time.', 'ncdlabs-site-access-policies');
      }
      if (startsAt.trim() !== '' && endsAt.trim() !== '') {
        const startTs = Date.parse(startsAt.replace(' ', 'T'));
        const endTs = Date.parse(endsAt.replace(' ', 'T'));
        if (!Number.isNaN(startTs) && !Number.isNaN(endTs) && startTs >= endTs) {
          next.starts_at = __('Start time must be earlier than end time.', 'ncdlabs-site-access-policies');
        }
      }
    }
    return next;
  };

  const goNext = async () => {
    const nextErrors = validatePolicyStep(step);
    setFieldErrors(nextErrors);
    if (hasFieldErrors(nextErrors)) {
      focusFirstError(nextErrors, POLICY_FIELD_IDS);
      return;
    }
    if (step === 1) {
      const ok = await validateScope();
      if (!ok) return;
    }
    setStep((s) => s + 1);
  };

  const resetForm = () => {
    if (editing && id) {
      void api<Policy>(`/policies/${id}`)
        .then((policy) => {
          setStep(0);
          applyPolicy(policy);
        })
        .catch((e: Error) => {
          setMessageOk(false);
          setMessage(e.message);
        });
      return;
    }
    applyCreateDefaults();
  };

  return (
    <>
      <PageHeader
        title={editing ? __('Edit policy', 'ncdlabs-site-access-policies') : __('Policy wizard', 'ncdlabs-site-access-policies')}
        description={__('What is protected? How should people sign in? Who should have access? What happens afterward?', 'ncdlabs-site-access-policies')}
      />

      <ol className="wpapm-wizard-steps" aria-label={__('Policy wizard progress', 'ncdlabs-site-access-policies')}>
        {steps.map(({ id, label }, i) => {
          const active = i === step;
          const done = i < step;
          const pendingN = steps.length - step - 1;
          const pendingStyle =
            !active && !done && pendingN > 0
              ? ({
                  '--wpapm-pending-i': i - step - 1,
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

      <div className="wpapm-panel">
        {step === 0 && (
          <div className="wpapm-field">
            <label htmlFor="wpapm-policy-scope-type">
              {__('Scope type', 'ncdlabs-site-access-policies')} <HelpTooltip>{__('Choose the requests this policy applies to.', 'ncdlabs-site-access-policies')}</HelpTooltip>
            </label>
            <select id="wpapm-policy-scope-type" value={scopeType} onChange={(e) => setScopeType(e.target.value)}>
              {scopeTypes.map((s) => (
                <option key={s.value} value={s.value}>
                  {s.label}
                </option>
              ))}
            </select>
          </div>
        )}

        {step === 1 && (
          <>
            <div className={fieldClassName(fieldErrors.name)}>
              <label htmlFor="wpapm-policy-name">{__('Policy name', 'ncdlabs-site-access-policies')}</label>
              <input
                id="wpapm-policy-name"
                value={name}
                onChange={(e) => {
                  setName(e.target.value);
                  clearFieldError('name');
                }}
                aria-invalid={Boolean(fieldErrors.name)}
                aria-describedby={fieldErrors.name ? 'wpapm-policy-name-error' : undefined}
              />
              <FieldError id="wpapm-policy-name-error">{fieldErrors.name}</FieldError>
            </div>
            {scopeType !== 'entire_site' && (
              <div className={fieldClassName(fieldErrors.scope_value)}>
                <label htmlFor="wpapm-policy-scope-value">
                  Scope value <HelpTooltip>{__('Examples: staging.example.org, /private/*, *.example.org', 'ncdlabs-site-access-policies')}</HelpTooltip>
                </label>
                <input
                  id="wpapm-policy-scope-value"
                  value={scopeValue}
                  onChange={(e) => {
                    setScopeValue(e.target.value);
                    clearFieldError('scope_value');
                  }}
                  aria-invalid={Boolean(fieldErrors.scope_value)}
                  aria-describedby={fieldErrors.scope_value ? 'wpapm-policy-scope-value-error' : undefined}
                />
                <FieldError id="wpapm-policy-scope-value-error">{fieldErrors.scope_value}</FieldError>
              </div>
            )}
            <Button variant="secondary" onClick={() => void validateScope()}>
              {__('Validate', 'ncdlabs-site-access-policies')}
            </Button>
            {errors.length > 0 && <p className="wpapm-field-error" role="alert">{errors.join(' ')}</p>}
            {examples.length > 0 && (
              <ul>
                {examples.map((ex) => (
                  <li key={ex}>{ex}</li>
                ))}
              </ul>
            )}
          </>
        )}

        {step === 2 && (
          <>
            <div className="wpapm-field">
              <label className="wpapm-checkbox">
                <input
                  type="checkbox"
                  checked={publicAccess}
                  onChange={(e) => {
                    const next = e.target.checked;
                    setPublicAccess(next);
                    if (next) {
                      priorAuthzRef.current = {
                        authzMode,
                        authzTree,
                        authzAdvanced,
                        roles,
                        capabilities,
                        users,
                        whoMatch,
                      };
                      setMethods([]);
                      setAuthzMode('allow_all');
                      setAuthzAdvanced(false);
                      setAuthzTree(pred('allow_all'));
                      clearFieldError('methods');
                    } else {
                      if (methods.length === 0) {
                        setMethods(['password']);
                      }
                      const prior = priorAuthzRef.current;
                      if (prior) {
                        setAuthzMode(prior.authzMode);
                        setAuthzTree(prior.authzTree);
                        setAuthzAdvanced(prior.authzAdvanced);
                        setRoles(prior.roles);
                        setCapabilities(prior.capabilities);
                        setUsers(prior.users);
                        setWhoMatch(prior.whoMatch);
                        priorAuthzRef.current = null;
                      }
                    }
                  }}
                />
                {__('Public / no sign-in required', 'ncdlabs-site-access-policies')}
              </label>
              {publicAccess ? (
                <Alert variant="danger">
                  {__(
                    'This policy allows anyone to access the selected route without signing in. Use only for narrowly scoped, non-sensitive routes. Authentication remains required by default for all other policies.',
                    'ncdlabs-site-access-policies'
                  )}
                </Alert>
              ) : null}
            </div>
            <fieldset
              id="wpapm-policy-methods"
              className={fieldClassName(fieldErrors.methods)}
              aria-invalid={Boolean(fieldErrors.methods)}
            >
              <legend>{__('Sign-in methods', 'ncdlabs-site-access-policies')}</legend>
            <div className="wpapm-checkbox-stack">
              {(['password', 'passkey', 'wordpress_login', 'idp'] as const).map((m) => {
                const available = methodAvailable(m);
                if (m === 'idp' || m === 'passkey') {
                  return (
                    <GatedCheckbox
                      key={m}
                      available={available}
                      feature={m === 'idp' ? 'identity_providers' : 'passkeys'}
                      checked={methods.includes(m)}
                      onChange={() => toggleMethod(m)}
                      disabled={publicAccess}
                    >
                      {m === 'idp'
                        ? __('Identity provider (SSO)', 'ncdlabs-site-access-policies')
                        : __('Passkey', 'ncdlabs-site-access-policies')}
                    </GatedCheckbox>
                  );
                }
                return (
                  <label key={m} className="wpapm-checkbox">
                    <input
                      type="checkbox"
                      checked={methods.includes(m) && available}
                      disabled={publicAccess || !available}
                      onChange={() => toggleMethod(m)}
                    />
                    {m === 'password'
                      ? __('Password', 'ncdlabs-site-access-policies')
                      : __('WordPress login', 'ncdlabs-site-access-policies')}
                  </label>
                );
              })}
            </div>
            <FieldError id="wpapm-policy-methods-error">{fieldErrors.methods}</FieldError>
            </fieldset>
            <div className="wpapm-field">
              <label htmlFor="wpapm-policy-auth-mode">{__('Combination', 'ncdlabs-site-access-policies')}</label>
              <select id="wpapm-policy-auth-mode" value={authMode} onChange={(e) => setAuthMode(e.target.value)}>
                <option value="any">{__('Any selected method', 'ncdlabs-site-access-policies')}</option>
                <option value="all">{__('All selected methods', 'ncdlabs-site-access-policies')}</option>
              </select>
            </div>
            {methods.includes('password') ? (
              <div className="wpapm-panel">
                <p className="wpapm-section-lead">
                  Optionally assign one vault password to this policy. The same vault password can be used by
                  other policies.
                </p>
                <div className="wpapm-field">
                  <label htmlFor="wpapm-policy-password">{__('Vault password', 'ncdlabs-site-access-policies')}</label>
                  <select
                    id="wpapm-policy-password"
                    value={passwordId ? String(passwordId) : ''}
                    onChange={(e) => setPasswordId(e.target.value ? Number(e.target.value) : null)}
                  >
                    <option value="">{__('Not assigned', 'ncdlabs-site-access-policies')}</option>
                    {vaultPasswords.map((pw) => (
                      <option key={pw.id} value={pw.id}>
                        {pw.name}
                      </option>
                    ))}
                  </select>
                  <p className="wpapm-field-hint">{__('Leave unset if you are not using a shared password yet.', 'ncdlabs-site-access-policies')}</p>
                </div>
                <div className={fieldClassName(fieldErrors.new_password_name)}>
                  <label htmlFor="wpapm-policy-password-new-name">{__('Create new vault password', 'ncdlabs-site-access-policies')}</label>
                  <input
                    id="wpapm-policy-password-new-name"
                    value={newPasswordName}
                    onChange={(e) => {
                      setNewPasswordName(e.target.value);
                      clearFieldError('new_password_name');
                    }}
                    placeholder={__('Name', 'ncdlabs-site-access-policies')}
                    aria-invalid={Boolean(fieldErrors.new_password_name)}
                    aria-describedby={fieldErrors.new_password_name ? 'wpapm-policy-password-new-name-error' : undefined}
                  />
                  <FieldError id="wpapm-policy-password-new-name-error">{fieldErrors.new_password_name}</FieldError>
                </div>
                <div className={fieldClassName(fieldErrors.new_password)}>
                  <label htmlFor="wpapm-policy-password-new-value">{__('Password value', 'ncdlabs-site-access-policies')}</label>
                  <PasswordInput
                    id="wpapm-policy-password-new-value"
                    value={newPasswordValue}
                    onChange={(e) => {
                      setNewPasswordValue(e.target.value);
                      clearFieldError('new_password');
                    }}
                    autoComplete="new-password"
                    aria-invalid={Boolean(fieldErrors.new_password)}
                    aria-describedby={fieldErrors.new_password ? 'wpapm-policy-password-new-value-error' : undefined}
                  />
                  <FieldError id="wpapm-policy-password-new-value-error">{fieldErrors.new_password}</FieldError>
                  <p className="wpapm-field-hint">
                    {__('Creates the credential in the Passwords vault without leaving this wizard.', 'ncdlabs-site-access-policies')}
                  </p>
                </div>
                <Button
                  variant="secondary"
                  disabled={creatingPassword}
                  onClick={() => void createVaultPassword()}
                >
                  {creatingPassword ? 'Saving…' : 'Create in vault'}
                </Button>
              </div>
            ) : null}
            {methods.includes('wordpress_login') ? (
              <div className={fieldClassName(fieldErrors.login_url)}>
                <label htmlFor="wpapm-policy-login-url">
                  {__('WordPress login page', 'ncdlabs-site-access-policies')}
                </label>
                <input
                  id="wpapm-policy-login-url"
                  value={loginUrl}
                  onChange={(e) => {
                    setLoginUrl(e.target.value);
                    clearFieldError('login_url');
                  }}
                  placeholder={detectedLoginPath}
                  autoComplete="off"
                  aria-invalid={Boolean(fieldErrors.login_url)}
                  aria-describedby={fieldErrors.login_url ? 'wpapm-policy-login-url-error' : undefined}
                />
                <FieldError id="wpapm-policy-login-url-error">{fieldErrors.login_url}</FieldError>
                <p className="wpapm-field-hint">
                  {__(
                    'Detected from this site. Confirm or enter the login address to whitelist so visitors can sign in without a redirect loop.',
                    'ncdlabs-site-access-policies'
                  )}
                </p>
                {loginUrl.trim() !== '' && loginUrl.trim() !== detectedLoginPath ? (
                  <p className="wpapm-field-hint">
                    {__('Detected address:', 'ncdlabs-site-access-policies')} {detectedLoginPath}{' '}
                    <Button variant="secondary" onClick={() => setLoginUrl(detectedLoginPath)}>
                      {__('Use detected', 'ncdlabs-site-access-policies')}
                    </Button>
                  </p>
                ) : null}
              </div>
            ) : null}
          </>
        )}

        {step === 3 && (
          <>
            {publicAccess ? (
              <Alert variant="info">
                {__('Public access is enabled: anyone can access this route without signing in. Authorization is set to allow all. Disable public access on the sign-in step to configure authorization.', 'ncdlabs-site-access-policies')}
              </Alert>
            ) : null}
            <p className="wpapm-section-lead">
              {summarizeAuthz(
                authzAdvanced
                  ? authzTree
                  : rebuildSimpleTree(authzMode, whoMatch, roles, capabilities, users)
              )}
            </p>
            {!publicAccess && (
              <>
                <div className="wpapm-field">
                  <label htmlFor="wpapm-policy-authz-style">{__('Authorization style', 'ncdlabs-site-access-policies')}</label>
              <select
                id="wpapm-policy-authz-style"
                value={authzAdvanced ? 'advanced' : 'simple'}
                onChange={(e) => {
                  const advanced = e.target.value === 'advanced';
                  setAuthzAdvanced(advanced);
                  if (!advanced) {
                    setAuthzTree(rebuildSimpleTree(authzMode, whoMatch, roles, capabilities, users));
                  }
                }}
              >
                <option value="simple">{__('Simple criteria', 'ncdlabs-site-access-policies')}</option>
                <option value="advanced">{__('Advanced boolean tree', 'ncdlabs-site-access-policies')}</option>
              </select>
            </div>
            {!authzAdvanced ? (
              <>
                <div className="wpapm-field">
                  <label htmlFor="wpapm-policy-authz-mode">{__('Who may access', 'ncdlabs-site-access-policies')}</label>
                  <select
                    id="wpapm-policy-authz-mode"
                    value={authzMode}
                    onChange={(e) => {
                      setAuthzMode(e.target.value);
                      setAuthzTree(rebuildSimpleTree(e.target.value, whoMatch, roles, capabilities, users));
                    }}
                  >
                    <option value="selected">{__('Roles / selected users', 'ncdlabs-site-access-policies')}</option>
                    <option value="any_logged_in">{__('Any logged-in WordPress user', 'ncdlabs-site-access-policies')}</option>
                    <option value="allow_all">{__('Allow after authentication', 'ncdlabs-site-access-policies')}</option>
                  </select>
                </div>
                {authzMode === 'selected' ? (
                  <>
                    <div className="wpapm-field">
                      <label htmlFor="wpapm-who-match">{__('When multiple criteria are set', 'ncdlabs-site-access-policies')}</label>
                      <select
                        id="wpapm-who-match"
                        value={whoMatch}
                        onChange={(e) => {
                          const match = e.target.value as 'any' | 'all';
                          setWhoMatch(match);
                          setAuthzTree(rebuildSimpleTree(authzMode, match, roles, capabilities, users));
                        }}
                      >
                        <option value="any">{__('Match any (OR)', 'ncdlabs-site-access-policies')}</option>
                        <option value="all">{__('Match all (AND)', 'ncdlabs-site-access-policies')}</option>
                      </select>
                      <p className="wpapm-field-hint">
                        {__('Example: users AND editor+ uses Match all with users and roles filled in.', 'ncdlabs-site-access-policies')}
                      </p>
                    </div>
                    <RoleMultiSelect
                      id="wpapm-policy-roles"
                      label={__('Roles', 'ncdlabs-site-access-policies')}
                      value={roles}
                      validationError={fieldErrors.roles}
                      onChange={(next) => {
                        setRoles(next);
                        clearFieldError('roles');
                        setAuthzTree(rebuildSimpleTree(authzMode, whoMatch, next, capabilities, users));
                      }}
                    />
                    <div className="wpapm-field">
                      <label htmlFor="wpapm-policy-capabilities">{__('Capabilities (comma-separated)', 'ncdlabs-site-access-policies')}</label>
                      <input
                        id="wpapm-policy-capabilities"
                        value={capabilities}
                        onChange={(e) => {
                          setCapabilities(e.target.value);
                          setAuthzTree(rebuildSimpleTree(authzMode, whoMatch, roles, e.target.value, users));
                        }}
                      />
                    </div>
                    <UserMultiSelect
                      id="wpapm-policy-users"
                      label={__('Selected users', 'ncdlabs-site-access-policies')}
                      value={users}
                      validationError={fieldErrors.users}
                      onChange={(ids) => {
                        setUsers(ids);
                        clearFieldError('users');
                        setAuthzTree(rebuildSimpleTree(authzMode, whoMatch, roles, capabilities, ids));
                      }}
                    />
                  </>
                ) : null}
              </>
            ) : (
              <AuthzTreeEditor value={authzTree} onChange={setAuthzTree} advanced />
            )}
              </>
            )}
          </>
        )}

        {step === 4 && (
          <>
            <div className={fieldClassName(fieldErrors.session_duration)}>
              <label htmlFor="wpapm-policy-session">{__('Session duration (seconds)', 'ncdlabs-site-access-policies')}</label>
              <input
                id="wpapm-policy-session"
                type="number"
                min={POLICY_SESSION_MIN_SECONDS}
                value={sessionDuration}
                onChange={(e) => {
                  setSessionDuration(Number(e.target.value));
                  clearFieldError('session_duration');
                }}
                aria-invalid={Boolean(fieldErrors.session_duration)}
                aria-describedby={fieldErrors.session_duration ? 'wpapm-policy-session-error' : undefined}
              />
              <FieldError id="wpapm-policy-session-error">{fieldErrors.session_duration}</FieldError>
            </div>
            <div className={fieldClassName(fieldErrors.idle_timeout)}>
              <label htmlFor="wpapm-policy-idle">{__('Idle timeout (seconds)', 'ncdlabs-site-access-policies')}</label>
              <input
                id="wpapm-policy-idle"
                type="number"
                min={IDLE_TIMEOUT_MIN_SECONDS}
                value={idleTimeout}
                onChange={(e) => {
                  setIdleTimeout(Number(e.target.value));
                  clearFieldError('idle_timeout');
                }}
                aria-invalid={Boolean(fieldErrors.idle_timeout)}
                aria-describedby={fieldErrors.idle_timeout ? 'wpapm-policy-idle-error' : undefined}
              />
              <FieldError id="wpapm-policy-idle-error">{fieldErrors.idle_timeout}</FieldError>
            </div>
          </>
        )}

        {step === 5 && (
          <>
            <label className="wpapm-checkbox">
              <input
                type="checkbox"
                checked={observeOnly}
                onChange={(e) => {
                  setObserveOnly(e.target.checked);
                  if (e.target.checked) setStatus('observe-only');
                }}
              />
              {__('Observe only', 'ncdlabs-site-access-policies')}
            </label>
            <div className="wpapm-field">
              <label htmlFor="wpapm-policy-status">{__('Status', 'ncdlabs-site-access-policies')}</label>
              <select
                id="wpapm-policy-status"
                value={status}
                onChange={(e) => {
                  setStatus(e.target.value);
                  setObserveOnly(e.target.value === 'observe-only');
                }}
              >
                <option value="draft">{__('Draft', 'ncdlabs-site-access-policies')}</option>
                <option value="enabled">{__('Enabled', 'ncdlabs-site-access-policies')}</option>
                <option value="disabled">{__('Disabled', 'ncdlabs-site-access-policies')}</option>
                <option value="observe-only">{__('Observe only', 'ncdlabs-site-access-policies')}</option>
                <option value="scheduled">{__('Scheduled', 'ncdlabs-site-access-policies')}</option>
                <option value="expired">{__('Expired', 'ncdlabs-site-access-policies')}</option>
              </select>
            </div>
            <div className="wpapm-field-row">
              <div className={fieldClassName(fieldErrors.starts_at)}>
                <label htmlFor="wpapm-policy-starts">{__('Starts at (UTC)', 'ncdlabs-site-access-policies')}</label>
                <input
                  id="wpapm-policy-starts"
                  type="datetime-local"
                  value={startsAt.replace(' ', 'T').slice(0, 16)}
                  onChange={(e) => {
                    setStartsAt(e.target.value ? e.target.value.replace('T', ' ') + ':00' : '');
                    clearFieldError('starts_at');
                    clearFieldError('ends_at');
                  }}
                  aria-invalid={Boolean(fieldErrors.starts_at)}
                  aria-describedby={fieldErrors.starts_at ? 'wpapm-policy-starts-error' : undefined}
                />
                <FieldError id="wpapm-policy-starts-error">{fieldErrors.starts_at}</FieldError>
                <p className="wpapm-field-hint">{__('Leave empty for no start boundary. Values are stored as UTC.', 'ncdlabs-site-access-policies')}</p>
              </div>
              <div className={fieldClassName(fieldErrors.ends_at)}>
                <label htmlFor="wpapm-policy-ends">{__('Ends at (UTC)', 'ncdlabs-site-access-policies')}</label>
                <input
                  id="wpapm-policy-ends"
                  type="datetime-local"
                  value={endsAt.replace(' ', 'T').slice(0, 16)}
                  onChange={(e) => {
                    setEndsAt(e.target.value ? e.target.value.replace('T', ' ') + ':00' : '');
                    clearFieldError('ends_at');
                    clearFieldError('starts_at');
                  }}
                  aria-invalid={Boolean(fieldErrors.ends_at)}
                  aria-describedby={fieldErrors.ends_at ? 'wpapm-policy-ends-error' : undefined}
                />
                <FieldError id="wpapm-policy-ends-error">{fieldErrors.ends_at}</FieldError>
                <p className="wpapm-field-hint">{__('Leave empty for no end boundary. Values are stored as UTC.', 'ncdlabs-site-access-policies')}</p>
              </div>
            </div>
          </>
        )}

        {step === 6 && (
          <pre className="wpapm-code-block">{JSON.stringify(payload, null, 2)}</pre>
        )}

        {step === 7 && (
          <>
            <div className="wpapm-setup-intro">
              <PepperGuide context={{ page: 'policies', action: 'wizard_complete' }} size="medium" compact />
              <div>
                <strong>{__('PePper is standing by to enforce your policies.', 'ncdlabs-site-access-policies')}</strong>
                <p className="wpapm-field-hint">
                  {__('Run the simulator, then activate when ready.', 'ncdlabs-site-access-policies')}
                </p>
              </div>
            </div>
            <div className="wpapm-actions">
              <Button variant="secondary" onClick={() => void runSim()}>
                {__('Run simulator', 'ncdlabs-site-access-policies')}
              </Button>
              <Button variant="secondary" onClick={() => void save('draft')}>
                {__('Save draft', 'ncdlabs-site-access-policies')}
              </Button>
              <Button onClick={() => void save('enabled')}>
                {__('Activate', 'ncdlabs-site-access-policies')}
              </Button>
            </div>
            {sim && <pre className="wpapm-code-block">{JSON.stringify(sim, null, 2)}</pre>}
          </>
        )}

        {message ? (
          <Alert variant={messageOk ? 'success' : 'danger'} role={messageOk ? 'status' : 'alert'}>
            {message}
          </Alert>
        ) : null}

        <div className="wpapm-actions wpapm-actions--form">
          <Button variant="danger" className="wpapm-actions__destructive" onClick={resetForm}>
            {__('Reset form', 'ncdlabs-site-access-policies')}
          </Button>
          <Button variant="secondary" disabled={step === 0} onClick={() => setStep((s) => s - 1)}>
            {__('Back', 'ncdlabs-site-access-policies')}
          </Button>
          {step < steps.length - 1 && (
            <Button
              onClick={() => {
                void goNext();
              }}
            >
              {__('Continue', 'ncdlabs-site-access-policies')}
            </Button>
          )}
        </div>
      </div>
    </>
  );
}
