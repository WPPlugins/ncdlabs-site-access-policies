import { useEffect, useMemo, useState, type CSSProperties } from 'react';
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
import { companionRequirementLabel, hasFeature } from '../lib/features';
import {
  type AuthzNode,
  authzPayload,
  fromLegacySimple,
  isSimpleCompatible,
  pred,
  summarizeAuthz,
} from '../lib/authzTree';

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
  'Select scope',
  'Configure scope',
  'Authentication',
  'Authorization',
  'Session',
  'Behavior',
  'Review',
  'Test & activate',
] as const;

const scopeTypes = [
  { value: 'entire_site', label: 'Entire site' },
  { value: 'exact_hostname', label: 'Exact hostname' },
  { value: 'wildcard_hostname', label: 'Wildcard hostname' },
  { value: 'exact_path', label: 'Exact path' },
  { value: 'wildcard_path', label: 'Wildcard path' },
  { value: 'hostname_and_path', label: 'Hostname and path' },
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
  };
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
  const [name, setName] = useState('Staging protection');
  const [scopeType, setScopeType] = useState('entire_site');
  const [scopeValue, setScopeValue] = useState('');
  const [methods, setMethods] = useState<string[]>(['password']);
  const [authMode, setAuthMode] = useState('any');
  const [passwordId, setPasswordId] = useState<number | null>(null);
  const [vaultPasswords, setVaultPasswords] = useState<VaultPassword[]>([]);
  const [newPasswordName, setNewPasswordName] = useState('Policy password');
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
  const [observeOnly, setObserveOnly] = useState(false);
  const [status, setStatus] = useState('enabled');
  const [examples, setExamples] = useState<string[]>([]);
  const [errors, setErrors] = useState<string[]>([]);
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
    setMethods(policy.auth_methods || []);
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
    setObserveOnly(policy.observe_only ?? policy.status === 'observe-only');
    setStatus(policy.status || 'draft');
    setExamples([]);
    setErrors([]);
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

  const methodAvailable = (m: string) => m !== 'idp' || hasFeature('identity_providers');

  const payload = useMemo(() => {
    const tree = authzAdvanced
      ? authzTree
      : rebuildSimpleTree(authzMode, whoMatch, roles, capabilities, users);
    return {
      name,
      status,
      observe_only: observeOnly,
      scope_type: scopeType,
      scope_value: scopeValue,
      auth_methods: methods.filter((m) => methodAvailable(m)),
      auth_mode: authMode,
      password_id: methods.includes('password') ? passwordId : null,
      authz: authzPayload(
        tree,
        authzMode === 'any_logged_in' ? 'any_logged_in' : authzMode === 'allow_all' ? 'allow_all' : 'default_deny'
      ),
      behavior: {
        session_duration: sessionDuration,
        idle_timeout: idleTimeout,
        default_action: 'allow',
      },
    };
  }, [
    name,
    status,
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
    setMethods((prev) => (prev.includes(m) ? prev.filter((x) => x !== m) : [...prev, m]));
  };

  const createVaultPassword = async () => {
    setCreatingPassword(true);
    try {
      const body: Record<string, unknown> = {
        name: newPasswordName || 'Policy password',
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
        wordpress_user: window.wpapmAdmin.user.id,
      }),
    });
    setSim(result);
  };

  const applyCreateDefaults = () => {
    setStep(0);
    setName('Staging protection');
    setScopeType('entire_site');
    setScopeValue('');
    setMethods(['password']);
    setAuthMode('any');
    setPasswordId(null);
    setNewPasswordName('Policy password');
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
    setSim(null);
    setMessage('');
    setMessageOk(false);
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
        title={editing ? 'Edit policy' : 'Policy wizard'}
        description="What is protected? How should people sign in? Who should have access? What happens afterward?"
      />

      <ol className="wpapm-wizard-steps" aria-label="Policy wizard progress">
        {steps.map((label, i) => {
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

      <div className="wpapm-panel">
        {step === 0 && (
          <div className="wpapm-field">
            <label>
              Scope type <HelpTooltip>Choose the requests this policy applies to.</HelpTooltip>
            </label>
            <select value={scopeType} onChange={(e) => setScopeType(e.target.value)}>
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
            <div className="wpapm-field">
              <label>Policy name</label>
              <input value={name} onChange={(e) => setName(e.target.value)} />
            </div>
            {scopeType !== 'entire_site' && (
              <div className="wpapm-field">
                <label>
                  Scope value <HelpTooltip>Examples: staging.example.org, /private/*, *.example.org</HelpTooltip>
                </label>
                <input value={scopeValue} onChange={(e) => setScopeValue(e.target.value)} />
              </div>
            )}
            <Button variant="secondary" onClick={() => void validateScope()}>
              Validate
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
            <div className="wpapm-checkbox-stack">
              {(['password', 'passkey', 'wordpress_login', 'idp'] as const).map((m) => {
                const available = methodAvailable(m);
                const label =
                  m === 'idp'
                    ? available
                      ? 'Identity provider (SSO)'
                      : `Identity provider (SSO) — ${companionRequirementLabel('identity_providers')}`
                    : m.replace('_', ' ');
                return (
                  <label key={m} className={`wpapm-checkbox${available ? '' : ' wpapm-checkbox--disabled'}`}>
                    <input
                      type="checkbox"
                      checked={methods.includes(m) && available}
                      disabled={!available}
                      onChange={() => toggleMethod(m)}
                    />
                    {label}
                  </label>
                );
              })}
            </div>
            <div className="wpapm-field">
              <label>Combination</label>
              <select value={authMode} onChange={(e) => setAuthMode(e.target.value)}>
                <option value="any">Any selected method</option>
                <option value="all">All selected methods</option>
              </select>
            </div>
            {methods.includes('password') ? (
              <div className="wpapm-panel">
                <p className="wpapm-section-lead">
                  Optionally assign one vault password to this policy. The same vault password can be used by
                  other policies.
                </p>
                <div className="wpapm-field">
                  <label htmlFor="wpapm-policy-password">Vault password</label>
                  <select
                    id="wpapm-policy-password"
                    value={passwordId ? String(passwordId) : ''}
                    onChange={(e) => setPasswordId(e.target.value ? Number(e.target.value) : null)}
                  >
                    <option value="">Not assigned</option>
                    {vaultPasswords.map((pw) => (
                      <option key={pw.id} value={pw.id}>
                        {pw.name}
                      </option>
                    ))}
                  </select>
                  <p className="wpapm-field-hint">Leave unset if you are not using a shared password yet.</p>
                </div>
                <div className="wpapm-field">
                  <label htmlFor="wpapm-policy-password-new-name">Create new vault password</label>
                  <input
                    id="wpapm-policy-password-new-name"
                    value={newPasswordName}
                    onChange={(e) => setNewPasswordName(e.target.value)}
                    placeholder="Name"
                  />
                </div>
                <div className="wpapm-field">
                  <label htmlFor="wpapm-policy-password-new-value">Password value</label>
                  <PasswordInput
                    id="wpapm-policy-password-new-value"
                    value={newPasswordValue}
                    onChange={(e) => setNewPasswordValue(e.target.value)}
                    autoComplete="new-password"
                  />
                  <p className="wpapm-field-hint">
                    Creates the credential in the Passwords vault without leaving this wizard.
                  </p>
                </div>
                <Button
                  variant="secondary"
                  disabled={creatingPassword || newPasswordValue.length < 8}
                  onClick={() => void createVaultPassword()}
                >
                  {creatingPassword ? 'Saving…' : 'Create in vault'}
                </Button>
              </div>
            ) : null}
          </>
        )}

        {step === 3 && (
          <>
            <p className="wpapm-section-lead">
              {summarizeAuthz(
                authzAdvanced
                  ? authzTree
                  : rebuildSimpleTree(authzMode, whoMatch, roles, capabilities, users)
              )}
            </p>
            <div className="wpapm-field">
              <label>Authorization style</label>
              <select
                value={authzAdvanced ? 'advanced' : 'simple'}
                onChange={(e) => {
                  const advanced = e.target.value === 'advanced';
                  setAuthzAdvanced(advanced);
                  if (!advanced) {
                    setAuthzTree(rebuildSimpleTree(authzMode, whoMatch, roles, capabilities, users));
                  }
                }}
              >
                <option value="simple">Simple criteria</option>
                <option value="advanced">Advanced boolean tree</option>
              </select>
            </div>
            {!authzAdvanced ? (
              <>
                <div className="wpapm-field">
                  <label>Who may access</label>
                  <select
                    value={authzMode}
                    onChange={(e) => {
                      setAuthzMode(e.target.value);
                      setAuthzTree(rebuildSimpleTree(e.target.value, whoMatch, roles, capabilities, users));
                    }}
                  >
                    <option value="selected">Roles / selected users</option>
                    <option value="any_logged_in">Any logged-in WordPress user</option>
                    <option value="allow_all">Allow after authentication</option>
                  </select>
                </div>
                {authzMode === 'selected' ? (
                  <>
                    <div className="wpapm-field">
                      <label htmlFor="wpapm-who-match">When multiple criteria are set</label>
                      <select
                        id="wpapm-who-match"
                        value={whoMatch}
                        onChange={(e) => {
                          const match = e.target.value as 'any' | 'all';
                          setWhoMatch(match);
                          setAuthzTree(rebuildSimpleTree(authzMode, match, roles, capabilities, users));
                        }}
                      >
                        <option value="any">Match any (OR)</option>
                        <option value="all">Match all (AND)</option>
                      </select>
                      <p className="wpapm-field-hint">
                        Example: users AND editor+ uses Match all with users and roles filled in.
                      </p>
                    </div>
                    <RoleMultiSelect
                      id="wpapm-policy-roles"
                      label="Roles"
                      value={roles}
                      onChange={(next) => {
                        setRoles(next);
                        setAuthzTree(rebuildSimpleTree(authzMode, whoMatch, next, capabilities, users));
                      }}
                    />
                    <div className="wpapm-field">
                      <label>Capabilities (comma-separated)</label>
                      <input
                        value={capabilities}
                        onChange={(e) => {
                          setCapabilities(e.target.value);
                          setAuthzTree(rebuildSimpleTree(authzMode, whoMatch, roles, e.target.value, users));
                        }}
                      />
                    </div>
                    <UserMultiSelect
                      id="wpapm-policy-users"
                      label="Selected users"
                      value={users}
                      onChange={(ids) => {
                        setUsers(ids);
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

        {step === 4 && (
          <>
            <div className="wpapm-field">
              <label>Session duration (seconds)</label>
              <input type="number" value={sessionDuration} onChange={(e) => setSessionDuration(Number(e.target.value))} />
            </div>
            <div className="wpapm-field">
              <label>Idle timeout (seconds)</label>
              <input type="number" value={idleTimeout} onChange={(e) => setIdleTimeout(Number(e.target.value))} />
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
              Observe only
            </label>
            <div className="wpapm-field">
              <label>Status</label>
              <select
                value={status}
                onChange={(e) => {
                  setStatus(e.target.value);
                  setObserveOnly(e.target.value === 'observe-only');
                }}
              >
                <option value="draft">Draft</option>
                <option value="enabled">Enabled</option>
                <option value="disabled">Disabled</option>
                <option value="observe-only">Observe only</option>
              </select>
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
                <strong>PePper is standing by to enforce your policies.</strong>
                <p className="wpapm-field-hint">
                  Run the simulator, then activate when ready.
                </p>
              </div>
            </div>
            <div className="wpapm-actions">
              <Button variant="secondary" onClick={() => void runSim()}>
                Run simulator
              </Button>
              <Button variant="secondary" onClick={() => void save('draft')}>
                Save draft
              </Button>
              <Button onClick={() => void save('enabled')}>
                Activate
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
            Reset form
          </Button>
          <Button variant="secondary" disabled={step === 0} onClick={() => setStep((s) => s - 1)}>
            Back
          </Button>
          {step < steps.length - 1 && (
            <Button
              onClick={async () => {
                if (step === 1) {
                  const ok = await validateScope();
                  if (!ok) return;
                }
                setStep((s) => s + 1);
              }}
            >
              Continue
            </Button>
          )}
        </div>
      </div>
    </>
  );
}
