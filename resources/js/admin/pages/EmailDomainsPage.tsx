import { useEffect, useState } from 'react';
import { api } from '../lib/api';
import { PageHeader } from '../components/layout/PageHeader';
import { Upgrade } from '../components/feedback/Upgrade';
import { Button } from '../components/ui/Button';
import { StatusBadge } from '../components/ui/StatusBadge';
import { hasFeature } from '../lib/features';
import { NoticeAlert, type Notice } from './shared/notice';

export function EmailDomainsPage() {
  const unlocked = hasFeature('email_domains');
  const [rows, setRows] = useState<Array<Record<string, unknown>>>([]);
  const [domain, setDomain] = useState('');
  const [mode, setMode] = useState('existing_only');
  const [defaultRole, setDefaultRole] = useState('subscriber');
  const [notice, setNotice] = useState<Notice | null>(null);
  const load = () => api<Array<Record<string, unknown>>>('/email-domains').then(setRows);

  useEffect(() => {
    if (unlocked) void load();
  }, [unlocked]);

  if (!unlocked) {
    return <><PageHeader title="Email Domains" description="Authorize exact email domains (Pro)." /><Upgrade edition="Pro" /></>;
  }

  const create = async () => {
    try {
      await api('/email-domains', { method: 'POST', body: JSON.stringify({ domain, mode, settings: { default_role: defaultRole } }) });
      setDomain('');
      setNotice({ message: 'Email domain added.', variant: 'success' });
      await load();
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    }
  };

  return (
    <>
      <PageHeader title="Email Domains" description="Manage exact-domain authorization and provisioning (Pro)." />
      <div className="wpapm-panel">
        <div className="wpapm-field"><label>Domain</label><input placeholder="example.org" value={domain} onChange={(e) => setDomain(e.target.value)} /></div>
        <div className="wpapm-field"><label>Mode</label><select value={mode} onChange={(e) => setMode(e.target.value)}><option value="existing_only">Existing users only</option><option value="create">Create users</option></select></div>
        <div className="wpapm-field"><label>Default role</label><input value={defaultRole} onChange={(e) => setDefaultRole(e.target.value)} /></div>
        <Button disabled={!domain.trim()} onClick={() => void create()}>Add domain</Button>
        <NoticeAlert notice={notice} onDismiss={() => setNotice(null)} />
      </div>
      <div className="wpapm-panel"><table className="wpapm-table wpapm-table--responsive">
        <thead><tr><th>Domain</th><th>Mode</th><th>Status</th><th>Settings</th></tr></thead>
        <tbody>{rows.length === 0 ? <tr><td colSpan={4}>No email domains configured.</td></tr> : rows.map((row) => (
          <tr key={String(row.id)}>
            <td data-label="Domain">{String(row.domain)}</td>
            <td data-label="Mode">{String(row.mode)}</td>
            <td data-label="Status"><StatusBadge status={String(row.status ?? '—')} /></td>
            <td data-label="Settings">{JSON.stringify(row.settings ?? {})}</td>
          </tr>
        ))}</tbody>
      </table></div>
    </>
  );
}

