import { useEffect, useState } from 'react';
import { api } from '../lib/api';
import { PageHeader } from '../components/layout/PageHeader';
import { Upgrade } from '../components/feedback/Upgrade';
import { hasFeature } from '../lib/features';
import { NoticeAlert, type Notice } from './shared/notice';

export function MultisitePage() {
  const templatesUnlocked = hasFeature('policy_templates');
  const [data, setData] = useState<Record<string, unknown> | null>(null);
  const [notice, setNotice] = useState<Notice | null>(null);
  useEffect(() => { api<Record<string, unknown>>('/multisite').then(setData).catch((e: Error) => setNotice({ message: e.message, variant: 'danger' })); }, []);

  const templates = Array.isArray(data?.templates) ? data.templates : [];
  return (
    <>
      <PageHeader title="Multisite" description="Network policy templates and license usage." />
      <NoticeAlert notice={notice} onDismiss={() => setNotice(null)} />
      <div className="wpapm-grid">
        <div className="wpapm-card"><div className="label">Multisite</div><div className="value">{data?.is_multisite ? 'Yes' : 'No'}</div></div>
        <div className="wpapm-card"><div className="label">Network active</div><div className="value">{data?.network_active ? 'Yes' : 'No'}</div></div>
        <div className="wpapm-card"><div className="label">Super admin bypass</div><div className="value">{data?.super_admin_bypass ? 'Yes' : 'No'}</div></div>
      </div>
      <div className="wpapm-panel"><h3 className="wpapm-section-title">License usage</h3><pre className="wpapm-code-block">{JSON.stringify(data?.license_usage ?? null, null, 2)}</pre></div>
      <div className="wpapm-panel">
        <h3 className="wpapm-section-title">Policy templates</h3>
        {templatesUnlocked ? (
          templates.length === 0 ? <p>No network templates available.</p> : <pre className="wpapm-code-block">{JSON.stringify(templates, null, 2)}</pre>
        ) : (
          <Upgrade edition="Agency" />
        )}
      </div>
    </>
  );
}

