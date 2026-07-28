import { useEffect, useState } from 'react';
import { api } from '../lib/api';
import { PageHeader } from '../components/layout/PageHeader';
import { Upgrade } from '../components/feedback/Upgrade';
import { Button } from '../components/ui/Button';
import { hasAnyFeature, hasFeature } from '../lib/features';
import { NoticeAlert, type Notice } from './shared/notice';

export function EnterprisePage() {
  const unlocked = hasAnyFeature('identity_providers', 'scim', 'compliance', 'siem');
  const [providers, setProviders] = useState<Array<Record<string, unknown>>>([]);
  const [scim, setScim] = useState<Record<string, unknown> | null>(null);
  const [siemEndpoints, setSiemEndpoints] = useState('');
  const [notice, setNotice] = useState<Notice | null>(null);

  useEffect(() => {
    if (!unlocked) return;
    if (hasFeature('identity_providers')) {
      api<Array<Record<string, unknown>>>('/enterprise/idp')
        .then(setProviders)
        .catch((e: Error) => setNotice({ message: e.message, variant: 'danger' }));
    }
    if (hasFeature('scim')) {
      api<Record<string, unknown>>('/enterprise/scim')
        .then(setScim)
        .catch((e: Error) => setNotice({ message: e.message, variant: 'danger' }));
    }
    if (hasFeature('siem')) {
      api<{ endpoints?: string[] }>('/enterprise/siem')
        .then((data) => setSiemEndpoints((data.endpoints || []).join('\n')))
        .catch((e: Error) => setNotice({ message: e.message, variant: 'danger' }));
    }
  }, [unlocked]);

  const downloadCompliance = async () => {
    if (!hasFeature('compliance')) return;
    try {
      const evidence = await api<Record<string, unknown>>('/enterprise/compliance');
      const href = URL.createObjectURL(new Blob([JSON.stringify(evidence, null, 2)], { type: 'application/json' }));
      const link = document.createElement('a');
      link.href = href;
      link.download = 'wpapm-compliance-evidence.json';
      link.click();
      URL.revokeObjectURL(href);
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    }
  };

  const saveSiem = async () => {
    if (!hasFeature('siem')) return;
    const endpoints = siemEndpoints
      .split('\n')
      .map((line) => line.trim())
      .filter(Boolean);
    try {
      const result = await api<{ endpoints: string[] }>('/enterprise/siem', {
        method: 'POST',
        body: JSON.stringify({ endpoints }),
      });
      setSiemEndpoints((result.endpoints || []).join('\n'));
      setNotice({ message: 'SIEM endpoints saved.', variant: 'success' });
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    }
  };

  if (!unlocked) {
    return (
      <>
        <PageHeader
          title="Enterprise"
          description="Identity providers, SCIM, SIEM, and compliance evidence."
        />
        <Upgrade edition="Enterprise" />
      </>
    );
  }

  return (
    <>
      <PageHeader
        title="Enterprise"
        description="Identity providers, SCIM, SIEM forwarding, and compliance evidence."
        primaryAction={
          hasFeature('compliance') ? (
            <Button onClick={() => void downloadCompliance()}>Download compliance evidence</Button>
          ) : undefined
        }
      />
      <NoticeAlert notice={notice} onDismiss={() => setNotice(null)} />
      {hasFeature('identity_providers') ? (
        <div className="wpapm-panel">
          <h3 className="wpapm-section-title">Identity providers</h3>
          <table className="wpapm-table wpapm-table--responsive">
            <thead>
              <tr>
                <th>Provider</th>
                <th>Type</th>
                <th>Configured</th>
              </tr>
            </thead>
            <tbody>
              {providers.length === 0 ? (
                <tr>
                  <td colSpan={3}>No identity providers configured yet.</td>
                </tr>
              ) : (
                providers.map((provider) => (
                  <tr key={String(provider.id)}>
                    <td data-label="Provider">{String(provider.label)}</td>
                    <td data-label="Type">{String(provider.type)}</td>
                    <td data-label="Configured">{provider.configured ? 'Yes' : 'No'}</td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      ) : null}
      {hasFeature('scim') ? (
        <div className="wpapm-panel">
          <h3 className="wpapm-section-title">SCIM</h3>
          <pre className="wpapm-code-block">{JSON.stringify(scim, null, 2)}</pre>
        </div>
      ) : null}
      {hasFeature('siem') ? (
        <div className="wpapm-panel">
          <h3 className="wpapm-section-title">SIEM endpoints</h3>
          <div className="wpapm-field">
            <label htmlFor="wpapm-siem-endpoints">Webhook URLs (one per line)</label>
            <textarea
              id="wpapm-siem-endpoints"
              className="wpapm-code-block"
              rows={6}
              value={siemEndpoints}
              onChange={(e) => setSiemEndpoints(e.target.value)}
            />
          </div>
          <Button onClick={() => void saveSiem()}>Save SIEM endpoints</Button>
        </div>
      ) : null}
    </>
  );
}

