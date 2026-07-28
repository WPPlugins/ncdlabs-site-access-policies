import { useEffect, useMemo, useState } from 'react';
import { api } from '../lib/api';
import { PageHeader } from '../components/layout/PageHeader';
import { Button } from '../components/ui/Button';
import { IconActionButton } from '../components/ui/IconActionButton';
import { Icons } from '../components/ui/icons';
import { StatusBadge } from '../components/ui/StatusBadge';
import { UserMultiSelect } from '../components/ui/UserMultiSelect';
import { ConfirmDialog } from '../components/overlays/ConfirmDialog';
import { NoticeAlert, type Notice } from './shared/notice';

export function UsersPage() {
  const [rows, setRows] = useState<Array<Record<string, unknown>>>([]);
  const [selectedIds, setSelectedIds] = useState<number[]>([]);
  const [notice, setNotice] = useState<Notice | null>(null);
  const [revokeTarget, setRevokeTarget] = useState<{
    path: string;
    title: string;
    body: string;
    wpUserId: number;
  } | null>(null);
  const [busy, setBusy] = useState(false);
  const load = () =>
    api<Array<Record<string, unknown>>>('/users').then((next) => {
      setRows(next.filter((row) => String(row.status ?? '') !== 'revoked'));
    });

  useEffect(() => { void load(); }, []);

  const authorizedIds = useMemo(
    () =>
      rows
        .map((row) => Number(row.wp_user_id ?? row.id))
        .filter((n) => Number.isInteger(n) && n > 0),
    [rows]
  );

  const authorize = async () => {
    if (!selectedIds.length) return;
    setBusy(true);
    try {
      for (const id of selectedIds) {
        await api(`/users/${id}/authorize`, { method: 'POST', body: '{}' });
      }
      const count = selectedIds.length;
      setSelectedIds([]);
      setNotice({
        message: count === 1 ? 'User authorized.' : `${count} users authorized.`,
        variant: 'success',
      });
      await load();
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    } finally {
      setBusy(false);
    }
  };

  const confirmRevoke = async () => {
    if (!revokeTarget) return;
    const { path, wpUserId } = revokeTarget;
    setBusy(true);
    try {
      await api(path, { method: 'POST' });
      setRows((prev) => prev.filter((row) => Number(row.wp_user_id) !== wpUserId));
      setNotice({ message: 'User authorization revoked.', variant: 'success' });
      setRevokeTarget(null);
      await load();
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <PageHeader title="Users" description="Authorize existing WordPress users without duplicating accounts." />
      <div className="wpapm-panel">
        <UserMultiSelect
          id="wpapm-authorize-users"
          label="Users to authorize"
          value={selectedIds}
          onChange={setSelectedIds}
          excludeIds={authorizedIds}
        />
        <Button disabled={!selectedIds.length || busy} onClick={() => void authorize()}>
          {selectedIds.length > 1 ? `Authorize ${selectedIds.length} users` : 'Authorize user'}
        </Button>
        <NoticeAlert notice={notice} onDismiss={() => setNotice(null)} />
      </div>
      <div className="wpapm-panel">
        <table className="wpapm-table wpapm-table--responsive">
          <thead><tr><th>User ID</th><th>Login</th><th>Email</th><th>Status</th><th>Last access</th><th></th></tr></thead>
          <tbody>
            {rows.length === 0 ? <tr><td colSpan={6}>No authorized users yet.</td></tr> : rows.map((row) => (
              <tr key={String(row.id ?? row.wp_user_id)}>
                <td data-label="User ID">{String(row.wp_user_id ?? row.id ?? '—')}</td>
                <td data-label="Login">{String(row.login ?? row.user_login ?? '—')}</td>
                <td data-label="Email">{String(row.email ?? row.user_email ?? '—')}</td>
                <td data-label="Status">
                  <StatusBadge status={String(row.status ?? '—')} />
                </td>
                <td data-label="Last access">{String(row.last_access_at ?? '—')}</td>
                <td>
                  <IconActionButton
                    label="Revoke"
                    variant="danger"
                    onClick={() => {
                      const wpUserId = Number(row.wp_user_id ?? row.id);
                      setRevokeTarget({
                        path: `/users/${wpUserId}/revoke`,
                        title: 'Revoke user?',
                        body: `This removes authorization for ${String(row.login ?? row.user_login ?? `user ${wpUserId}`)}.`,
                        wpUserId,
                      });
                    }}
                  >
                    <Icons.trash />
                  </IconActionButton>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <ConfirmDialog
        open={revokeTarget !== null}
        title={revokeTarget?.title ?? 'Revoke user?'}
        confirmLabel="Revoke user"
        busy={busy}
        onConfirm={() => void confirmRevoke()}
        onClose={() => setRevokeTarget(null)}
      >
        <p>{revokeTarget?.body}</p>
      </ConfirmDialog>
    </>
  );
}

