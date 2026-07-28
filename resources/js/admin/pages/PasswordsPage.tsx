import { useEffect, useState } from 'react';
import { api } from '../lib/api';
import { PageHeader } from '../components/layout/PageHeader';
import { Alert } from '../components/feedback/Alert';
import { Button } from '../components/ui/Button';
import { IconActionButton } from '../components/ui/IconActionButton';
import { Icons } from '../components/ui/icons';
import { PasswordInput } from '../components/ui/PasswordInput';
import { StatusBadge } from '../components/ui/StatusBadge';
import { ConfirmDialog } from '../components/overlays/ConfirmDialog';
import { CheckboxMultiSelect } from '../components/ui/CheckboxMultiSelect';

type VaultPassword = {
  id: number;
  name: string;
  status: string;
  configured?: boolean;
  expires_at?: string | null;
  policy_ids?: number[];
  policies?: Array<{ id: number; name: string }>;
};

type PolicyRow = {
  id: number;
  name: string;
  is_default?: boolean;
  password_id?: number | null;
};

export function PasswordsPage() {
  const [rows, setRows] = useState<VaultPassword[]>([]);
  const [policies, setPolicies] = useState<PolicyRow[]>([]);
  const [name, setName] = useState('Staging password');
  const [password, setPassword] = useState('');
  const [createPolicyIds, setCreatePolicyIds] = useState<string[]>([]);
  const [assignments, setAssignments] = useState<Record<string, string[]>>({});
  const [rotationPasswords, setRotationPasswords] = useState<Record<string, string>>({});
  const [expirations, setExpirations] = useState<Record<string, string>>({});
  const [msg, setMsg] = useState('');
  const [msgVariant, setMsgVariant] = useState<'success' | 'danger'>('success');
  const [revokeId, setRevokeId] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const policyOptions = policies
    .filter((p) => !p.is_default)
    .map((p) => ({
      value: String(p.id),
      title: p.name,
      meta: p.password_id ? `Currently vault #${p.password_id}` : 'No password',
    }));

  const load = async () => {
    const [passwordRows, policyRows] = await Promise.all([
      api<VaultPassword[]>('/passwords'),
      api<PolicyRow[]>('/policies'),
    ]);
    setRows(passwordRows);
    setPolicies(policyRows);
    setExpirations(
      Object.fromEntries(
        passwordRows.map((row) => [
          String(row.id),
          typeof row.expires_at === 'string' ? row.expires_at.slice(0, 10) : '',
        ])
      )
    );
    setAssignments(
      Object.fromEntries(
        passwordRows.map((row) => [String(row.id), (row.policy_ids || []).map(String)])
      )
    );
  };

  useEffect(() => {
    void load().catch((e: Error) => {
      setMsgVariant('danger');
      setMsg(e.message);
    });
  }, []);

  const create = async () => {
    try {
      await api('/passwords', {
        method: 'POST',
        body: JSON.stringify({
          name,
          password,
          policy_ids: createPolicyIds.map(Number).filter((n) => n > 0),
        }),
      });
      setPassword('');
      setCreatePolicyIds([]);
      setMsgVariant('success');
      setMsg('Password saved to the vault.');
      await load();
    } catch (e) {
      setMsgVariant('danger');
      setMsg((e as Error).message);
    }
  };

  const saveAssignment = async (id: string) => {
    try {
      await api(`/passwords/${id}/assign`, {
        method: 'POST',
        body: JSON.stringify({
          policy_ids: (assignments[id] || []).map(Number).filter((n) => n > 0),
        }),
      });
      setMsgVariant('success');
      setMsg('Policy association updated.');
      await load();
    } catch (e) {
      setMsgVariant('danger');
      setMsg((e as Error).message);
    }
  };

  const rotate = async (id: string) => {
    try {
      await api(`/passwords/${id}/rotate`, {
        method: 'POST',
        body: JSON.stringify({ password: rotationPasswords[id] || '' }),
      });
      setRotationPasswords((current) => ({ ...current, [id]: '' }));
      setMsgVariant('success');
      setMsg('Password rotated.');
      await load();
    } catch (e) {
      setMsgVariant('danger');
      setMsg((e as Error).message);
    }
  };

  const saveExpiration = async (id: string) => {
    try {
      await api(`/passwords/${id}/expiration`, {
        method: 'POST',
        body: JSON.stringify({ expires_at: expirations[id] || null }),
      });
      setMsgVariant('success');
      setMsg('Expiration updated.');
      await load();
    } catch (e) {
      setMsgVariant('danger');
      setMsg((e as Error).message);
    }
  };

  const confirmRevoke = async () => {
    if (!revokeId) return;
    setBusy(true);
    try {
      await api(`/passwords/${revokeId}/revoke`, { method: 'POST' });
      setRevokeId(null);
      setMsgVariant('success');
      setMsg('Password revoked.');
      await load();
    } catch (e) {
      setMsgVariant('danger');
      setMsg((e as Error).message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <PageHeader
        title="Passwords"
        description="Vault of named shared credentials. Assign one password to many policies; each policy may use at most one."
        help="Hashes are never shown. Forgotten passwords are replaced (rotated), not recovered. Association is optional."
      />
      {msg ? (
        <Alert
          variant={msgVariant}
          title={msgVariant === 'success' ? 'Saved' : 'Error'}
          role={msgVariant === 'danger' ? 'alert' : 'status'}
          onDismiss={() => setMsg('')}
        >
          {msg}
        </Alert>
      ) : null}
      <div className="wpapm-panel">
        <div className="wpapm-field">
          <label htmlFor="wpapm-password-name">Name</label>
          <input id="wpapm-password-name" value={name} onChange={(e) => setName(e.target.value)} />
        </div>
        <div className="wpapm-field">
          <label htmlFor="wpapm-password-create">New password</label>
          <PasswordInput
            id="wpapm-password-create"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            autoComplete="new-password"
          />
          <p className="wpapm-field-hint">
            After save, only “Password configured” is shown — never the value or hash.
          </p>
        </div>
        <CheckboxMultiSelect
          id="wpapm-password-create-policies"
          label="Assign to policies"
          options={policyOptions}
          value={createPolicyIds}
          onChange={setCreatePolicyIds}
          emptyMessage="No policies yet — create the password now and assign later."
          hint="Each selected policy will use this vault password (replacing any previous assignment)."
        />
        <Button onClick={() => void create()}>Add password</Button>
      </div>
      <div className="wpapm-vault-list" aria-label="Password vault">
        {rows.length === 0 ? (
          <div className="wpapm-panel">
            <p className="wpapm-field-hint">No vault passwords yet. Add one above.</p>
          </div>
        ) : null}
        {rows.map((r) => {
          const id = String(r.id);
          return (
            <article key={id} className="wpapm-panel wpapm-vault-card">
              <header className="wpapm-vault-card__header">
                <div className="wpapm-vault-card__identity">
                  <h3 className="wpapm-vault-card__title">{r.name}</h3>
                  <StatusBadge status={r.status} />
                </div>
                <IconActionButton label="Revoke" variant="danger" onClick={() => setRevokeId(id)}>
                  <Icons.trash />
                </IconActionButton>
              </header>

              <div className="wpapm-vault-card__grid">
                <section className="wpapm-vault-card__section" aria-labelledby={`wpapm-vault-policies-${id}`}>
                  <h4 id={`wpapm-vault-policies-${id}`} className="wpapm-vault-card__label">
                    Assigned policies
                  </h4>
                  <CheckboxMultiSelect
                    id={`wpapm-password-policies-${id}`}
                    label={`Assigned policies for ${r.name}`}
                    labelHidden
                    options={policyOptions}
                    value={assignments[id] || []}
                    onChange={(next) => setAssignments((current) => ({ ...current, [id]: next }))}
                    emptyMessage="No policies available."
                  />
                  <Button variant="secondary" size="compact" onClick={() => void saveAssignment(id)}>
                    Save assignment
                  </Button>
                </section>

                <section className="wpapm-vault-card__section" aria-labelledby={`wpapm-vault-rotate-${id}`}>
                  <h4 id={`wpapm-vault-rotate-${id}`} className="wpapm-vault-card__label">
                    Rotate password
                  </h4>
                  <PasswordInput
                    aria-label={`New password for ${r.name}`}
                    value={rotationPasswords[id] || ''}
                    onChange={(e) =>
                      setRotationPasswords((current) => ({ ...current, [id]: e.target.value }))
                    }
                    autoComplete="new-password"
                  />
                  <Button variant="secondary" size="compact" onClick={() => void rotate(id)}>
                    Rotate
                  </Button>
                </section>

                <section className="wpapm-vault-card__section" aria-labelledby={`wpapm-vault-expires-${id}`}>
                  <h4 id={`wpapm-vault-expires-${id}`} className="wpapm-vault-card__label">
                    Expiration
                  </h4>
                  <input
                    type="date"
                    aria-label={`Expiration for ${r.name}`}
                    value={expirations[id] || ''}
                    onChange={(e) =>
                      setExpirations((current) => ({ ...current, [id]: e.target.value }))
                    }
                  />
                  <Button variant="secondary" size="compact" onClick={() => void saveExpiration(id)}>
                    Save expiration
                  </Button>
                </section>
              </div>
            </article>
          );
        })}
      </div>
      <ConfirmDialog
        open={revokeId !== null}
        title="Revoke password?"
        confirmLabel="Revoke"
        busy={busy}
        onConfirm={() => void confirmRevoke()}
        onClose={() => setRevokeId(null)}
      >
        <p>
          This credential will stop working immediately and will be removed from any assigned policies.
        </p>
      </ConfirmDialog>
    </>
  );
}
