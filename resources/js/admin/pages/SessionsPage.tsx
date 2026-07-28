import { useEffect, useState } from 'react';
import { api } from '../lib/api';
import { PageHeader } from '../components/layout/PageHeader';
import { IconActionButton } from '../components/ui/IconActionButton';
import { Icons } from '../components/ui/icons';
import { ConfirmDialog } from '../components/overlays/ConfirmDialog';
import { NoticeAlert, type Notice } from './shared/notice';

export function SessionsPage() {
  const [rows, setRows] = useState<Array<Record<string, unknown>>>([]);
  const [notice, setNotice] = useState<Notice | null>(null);
  const [revokeTarget, setRevokeTarget] = useState<{ path: string; title: string; body: string } | null>(null);
  const [busy, setBusy] = useState(false);
  const load = () => api<Array<Record<string, unknown>>>('/sessions')
    .then(setRows)
    .catch((e: Error) => setNotice({ message: e.message, variant: 'danger' }));
  useEffect(() => { void load(); }, []);

  const confirmRevoke = async () => {
    if (!revokeTarget) return;
    setBusy(true);
    try {
      await api(revokeTarget.path, { method: 'POST' });
      await load();
      setNotice({ message: 'Session revoked.', variant: 'success' });
      setRevokeTarget(null);
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <PageHeader title="Sessions" description="View and revoke active authorization sessions." />
      <NoticeAlert notice={notice} onDismiss={() => setNotice(null)} />
      <div className="wpapm-panel">
        <table className="wpapm-table wpapm-table--responsive">
          <thead><tr><th>ID</th><th>Authentication</th><th>Type</th><th>IP address</th><th>Expires</th><th></th></tr></thead>
          <tbody>
            {rows.length === 0 ? <tr><td colSpan={6}>No active sessions.</td></tr> : rows.map((row) => (
              <tr key={String(row.id)}>
                <td>{String(row.id)}</td><td>{String(row.auth_method ?? '—')}</td><td>{String(row.session_type ?? '—')}</td>
                <td>{String(row.ip_address ?? '—')}</td><td>{String(row.expires_at ?? '—')}</td>
                <td>
                  <IconActionButton
                    label="Revoke"
                    variant="danger"
                    onClick={() => setRevokeTarget({
                      path: `/sessions/${row.id}/revoke`,
                      title: 'Revoke session?',
                      body: `Session ${String(row.id)} will be ended immediately.`,
                    })}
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
        title={revokeTarget?.title ?? 'Revoke session?'}
        confirmLabel="Revoke session"
        busy={busy}
        onConfirm={() => void confirmRevoke()}
        onClose={() => setRevokeTarget(null)}
      >
        <p>{revokeTarget?.body}</p>
      </ConfirmDialog>
    </>
  );
}

