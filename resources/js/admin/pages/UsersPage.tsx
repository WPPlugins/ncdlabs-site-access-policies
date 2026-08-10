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
import { __ } from '../lib/i18n';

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
      <PageHeader title={__('Users', 'ncdlabs-site-access-policies')} description={__('Authorize existing WordPress users without duplicating accounts.', 'ncdlabs-site-access-policies')} />
      <div className="wpapm-panel">
        <UserMultiSelect
          id="wpapm-authorize-users"
          label={__('Users to authorize', 'ncdlabs-site-access-policies')}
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
          <thead><tr><th>{__('User ID', 'ncdlabs-site-access-policies')}</th><th>{__('Login', 'ncdlabs-site-access-policies')}</th><th>{__('Email', 'ncdlabs-site-access-policies')}</th><th>{__('Status', 'ncdlabs-site-access-policies')}</th><th>{__('Last access', 'ncdlabs-site-access-policies')}</th><th></th></tr></thead>
          <tbody>
            {rows.length === 0 ? <tr><td colSpan={6}>{__('No authorized users yet.', 'ncdlabs-site-access-policies')}</td></tr> : rows.map((row) => (
              <tr key={String(row.id ?? row.wp_user_id)}>
                <td data-label={__('User ID', 'ncdlabs-site-access-policies')}>{String(row.wp_user_id ?? row.id ?? '—')}</td>
                <td data-label={__('Login', 'ncdlabs-site-access-policies')}>{String(row.login ?? row.user_login ?? '—')}</td>
                <td data-label={__('Email', 'ncdlabs-site-access-policies')}>{String(row.email ?? row.user_email ?? '—')}</td>
                <td data-label={__('Status', 'ncdlabs-site-access-policies')}>
                  <StatusBadge status={String(row.status ?? '—')} />
                </td>
                <td data-label={__('Last access', 'ncdlabs-site-access-policies')}>{String(row.last_access_at ?? '—')}</td>
                <td>
                  <IconActionButton
                    label={__('Revoke', 'ncdlabs-site-access-policies')}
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
        confirmLabel={__('Revoke user', 'ncdlabs-site-access-policies')}
        busy={busy}
        onConfirm={() => void confirmRevoke()}
        onClose={() => setRevokeTarget(null)}
      >
        <p>{revokeTarget?.body}</p>
      </ConfirmDialog>
    </>
  );
}

