import { useEffect, useState } from 'react';
import { api } from '../lib/api';
import { PageHeader } from '../components/layout/PageHeader';
import { IconActionButton } from '../components/ui/IconActionButton';
import { Icons } from '../components/ui/icons';
import { ConfirmDialog } from '../components/overlays/ConfirmDialog';
import { NoticeAlert, type Notice } from './shared/notice';
import { __, sprintf } from '../lib/i18n';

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
      setNotice({ message: __('Session revoked.', 'ncdlabs-site-access-policies'), variant: 'success' });
      setRevokeTarget(null);
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <PageHeader title={__('Sessions', 'ncdlabs-site-access-policies')} description={__('View and revoke active authorization sessions.', 'ncdlabs-site-access-policies')} />
      <NoticeAlert notice={notice} onDismiss={() => setNotice(null)} />
      <div className="wpapm-panel">
        <table className="wpapm-table wpapm-table--responsive">
          <caption className="screen-reader-text">{__('Active authorization sessions', 'ncdlabs-site-access-policies')}</caption>
          <thead><tr><th>{__('ID', 'ncdlabs-site-access-policies')}</th><th>{__('Authentication', 'ncdlabs-site-access-policies')}</th><th>{__('Type', 'ncdlabs-site-access-policies')}</th><th>{__('IP address', 'ncdlabs-site-access-policies')}</th><th>{__('Expires', 'ncdlabs-site-access-policies')}</th><th scope="col">{__('Actions', 'ncdlabs-site-access-policies')}</th></tr></thead>
          <tbody>
            {rows.length === 0 ? <tr><td colSpan={6}>{__('No active sessions.', 'ncdlabs-site-access-policies')}</td></tr> : rows.map((row) => (
              <tr key={String(row.id)}>
                <td>{String(row.id)}</td><td>{String(row.auth_method ?? '—')}</td><td>{String(row.session_type ?? '—')}</td>
                <td>{String(row.ip_address ?? '—')}</td><td>{String(row.expires_at ?? '—')}</td>
                <td>
                  <IconActionButton
                    label={__('Revoke', 'ncdlabs-site-access-policies')}
                    variant="danger"
                    onClick={() => setRevokeTarget({
                      path: `/sessions/${row.id}/revoke`,
                      title: __('Revoke session?', 'ncdlabs-site-access-policies'),
                      body: sprintf(
                        /* translators: %s: session identifier */
                        __('Session %s will be ended immediately.', 'ncdlabs-site-access-policies'),
                        String(row.id)
                      ),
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
        title={revokeTarget?.title ?? __('Revoke session?', 'ncdlabs-site-access-policies')}
        confirmLabel={__('Revoke session', 'ncdlabs-site-access-policies')}
        busy={busy}
        onConfirm={() => void confirmRevoke()}
        onClose={() => setRevokeTarget(null)}
      >
        <p>{revokeTarget?.body}</p>
      </ConfirmDialog>
    </>
  );
}

