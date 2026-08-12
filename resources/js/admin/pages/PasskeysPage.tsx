import { useEffect, useState } from 'react';
import { api } from '../lib/api';
import { credentialToJson, preparePublicKeyCreationOptions } from '../lib/webauthn';
import { PageHeader } from '../components/layout/PageHeader';
import { Upgrade } from '../components/feedback/Upgrade';
import { Button } from '../components/ui/Button';
import { EditableRowActions } from '../components/ui/EditableRowActions';
import { StatusBadge } from '../components/ui/StatusBadge';
import { ConfirmDialog } from '../components/overlays/ConfirmDialog';
import { NoticeAlert, type Notice } from './shared/notice';
import { __ } from '../lib/i18n';
import { hasFeature } from '../lib/features';

export function PasskeysPage() {
  const unlocked = hasFeature('passkeys');
  const defaultLabel = window.wpapmAdmin?.user?.name?.trim() || 'Passkey';
  const [rows, setRows] = useState<Array<Record<string, unknown>>>([]);
  const [labelDrafts, setLabelDrafts] = useState<Record<string, string>>({});
  const [editingId, setEditingId] = useState<string | null>(null);
  const [enrollLabel, setEnrollLabel] = useState(defaultLabel);
  const [notice, setNotice] = useState<Notice | null>(null);
  const [enrolling, setEnrolling] = useState(false);
  const [savingLabelId, setSavingLabelId] = useState<string | null>(null);
  const [revokeTarget, setRevokeTarget] = useState<{ path: string; title: string; body: string } | null>(null);
  const [busy, setBusy] = useState(false);

  const load = async () => {
    const next = await api<Array<Record<string, unknown>>>('/passkeys');
    setRows(next);
    setLabelDrafts(
      Object.fromEntries(
        next.map((row) => [
          String(row.id),
          String(row.label ?? ''),
        ])
      )
    );
  };

  useEffect(() => {
    if (unlocked) void load();
  }, [unlocked]);

  if (!unlocked) {
    return (
      <>
        <PageHeader
          title={__('Passkeys', 'ncdlabs-site-access-policies')}
          description={__('WebAuthn credentials with cryptographic attestation verification (Pro).', 'ncdlabs-site-access-policies')}
        />
        <Upgrade edition="Pro" />
      </>
    );
  }

  const enroll = async () => {
    setNotice(null);
    setEnrolling(true);
    try {
      if (!window.PublicKeyCredential) {
        setNotice({ message: 'WebAuthn is not available in this browser.', variant: 'info' });
        return;
      }
      const options = await api<Record<string, unknown>>('/passkeys/register/options', { method: 'POST', body: '{}' });
      const credential = await navigator.credentials.create({
        publicKey: preparePublicKeyCreationOptions(options),
      });
      if (!credential || !(credential instanceof PublicKeyCredential)) {
        setNotice({ message: 'Passkey enrollment was cancelled.', variant: 'info' });
        return;
      }
      await api('/passkeys/register', {
        method: 'POST',
        body: JSON.stringify({
          label: enrollLabel.trim() || defaultLabel,
          credential: await credentialToJson(credential),
        }),
      });
      setNotice({ message: 'Passkey enrolled successfully.', variant: 'success' });
      setEnrollLabel(defaultLabel);
      await load();
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    } finally {
      setEnrolling(false);
    }
  };

  const beginEdit = (id: string, currentLabel: string) => {
    setEditingId(id);
    setLabelDrafts((prev) => ({ ...prev, [id]: currentLabel }));
    setNotice(null);
  };

  const cancelEdit = (id: string, currentLabel: string) => {
    setLabelDrafts((prev) => ({ ...prev, [id]: currentLabel }));
    setEditingId((current) => (current === id ? null : current));
  };

  const saveLabel = async (id: string) => {
    const label = (labelDrafts[id] ?? '').trim();
    if (!label) {
      setNotice({ message: 'Label is required.', variant: 'danger' });
      return;
    }
    setSavingLabelId(id);
    setNotice(null);
    try {
      await api(`/passkeys/${id}/label`, {
        method: 'POST',
        body: JSON.stringify({ label }),
      });
      setEditingId(null);
      setNotice({ message: 'Label updated.', variant: 'success' });
      await load();
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    } finally {
      setSavingLabelId(null);
    }
  };

  const confirmRevoke = async () => {
    if (!revokeTarget) return;
    setBusy(true);
    try {
      await api(revokeTarget.path, { method: 'POST' });
      setEditingId(null);
      await load();
      setNotice({ message: 'Passkey revoked.', variant: 'success' });
      setRevokeTarget(null);
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    } finally {
      setBusy(false);
    }
  };

  const associatedUserCell = (row: Record<string, unknown>) => {
    const name = typeof row.wp_user_name === 'string' && row.wp_user_name.trim() !== ''
      ? row.wp_user_name.trim()
      : null;
    if (name) {
      return name;
    }
    return row.wp_user_id != null ? `User #${String(row.wp_user_id)}` : '—';
  };

  return (
    <>
      <PageHeader
        title={__('Passkeys', 'ncdlabs-site-access-policies')}
        description={__('WebAuthn credentials with cryptographic attestation verification. Passkeys linked to WordPress users default to that user’s name.', 'ncdlabs-site-access-policies')}
        primaryAction={
          <Button onClick={() => void enroll()} loading={enrolling}>{__('Enroll passkey', 'ncdlabs-site-access-policies')}</Button>
        }
      />
      <NoticeAlert notice={notice} onDismiss={() => setNotice(null)} />
      <div className="wpapm-panel">
        <div className="wpapm-field">
          <label htmlFor="wpapm-passkey-label">{__('Label', 'ncdlabs-site-access-policies')}</label>
          <input
            id="wpapm-passkey-label"
            type="text"
            value={enrollLabel}
            onChange={(e) => setEnrollLabel(e.target.value)}
            placeholder={defaultLabel}
            autoComplete="off"
          />
          <p className="wpapm-field-hint">{__('Defaults to your WordPress display name. You can rename any passkey later.', 'ncdlabs-site-access-policies')}</p>
        </div>
      </div>
      <div className="wpapm-panel">
        <table className="wpapm-table wpapm-table--responsive">
          <thead>
            <tr>
              <th>{__('Label', 'ncdlabs-site-access-policies')}</th>
              <th>{__('Associated User', 'ncdlabs-site-access-policies')}</th>
              <th>{__('Status', 'ncdlabs-site-access-policies')}</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            {rows.length === 0 ? (
              <tr>
                <td colSpan={4}>{__('No passkeys enrolled yet.', 'ncdlabs-site-access-policies')}</td>
              </tr>
            ) : (
              rows.map((r) => {
                const id = String(r.id);
                const currentLabel = String(r.label ?? '');
                const draft = labelDrafts[id] ?? currentLabel;
                const editing = editingId === id;
                const dirty = draft.trim() !== currentLabel.trim();
                return (
                  <tr key={id}>
                    <td data-label={__('Label', 'ncdlabs-site-access-policies')}>
                      {editing ? (
                        <input
                          type="text"
                          value={draft}
                          aria-label={`Label for passkey ${id}`}
                          onChange={(e) => setLabelDrafts((prev) => ({ ...prev, [id]: e.target.value }))}
                          autoComplete="off"
                        />
                      ) : (
                        currentLabel || '—'
                      )}
                    </td>
                    <td data-label={__('Associated User', 'ncdlabs-site-access-policies')}>{associatedUserCell(r)}</td>
                    <td data-label={__('Status', 'ncdlabs-site-access-policies')}>
                      <StatusBadge status={String(r.status ?? '—')} />
                    </td>
                    <td data-label={__('Actions', 'ncdlabs-site-access-policies')}>
                      <EditableRowActions
                        editing={editing}
                        busy={savingLabelId === id}
                        saveDisabled={!dirty || !draft.trim()}
                        onEdit={() => beginEdit(id, currentLabel)}
                        onCancel={() => cancelEdit(id, currentLabel)}
                        onSave={() => void saveLabel(id)}
                        onRevoke={() =>
                          setRevokeTarget({
                            path: `/passkeys/${r.id}/revoke`,
                            title: 'Revoke passkey?',
                            body: `The passkey “${currentLabel || draft}” will no longer be accepted.`,
                          })
                        }
                      />
                    </td>
                  </tr>
                );
              })
            )}
          </tbody>
        </table>
      </div>
      <ConfirmDialog
        open={revokeTarget !== null}
        title={revokeTarget?.title ?? 'Revoke passkey?'}
        confirmLabel={__('Revoke passkey', 'ncdlabs-site-access-policies')}
        busy={busy}
        onConfirm={() => void confirmRevoke()}
        onClose={() => setRevokeTarget(null)}
      >
        <p>{revokeTarget?.body}</p>
      </ConfirmDialog>
    </>
  );
}

