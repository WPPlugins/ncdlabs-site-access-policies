import { useState } from 'react';
import { api } from '../lib/api';
import { PageHeader } from '../components/layout/PageHeader';
import { Upgrade } from '../components/feedback/Upgrade';
import { Button } from '../components/ui/Button';
import { hasFeature } from '../lib/features';
import { NoticeAlert, type Notice } from './shared/notice';
import { __ } from '../lib/i18n';

export function ImportExportPage() {
  const importUnlocked = hasFeature('full_import_export');
  const [payload, setPayload] = useState('');
  const [notice, setNotice] = useState<Notice | null>(null);

  return (
    <>
      <PageHeader title={__('Import / Export', 'ncdlabs-site-access-policies')} description={__('Configuration backup and restore. Full import is Pro.', 'ncdlabs-site-access-policies')} />
      <div className="wpapm-actions">
        <Button onClick={() => api<Record<string, unknown>>('/import-export/export')
          .then((d) => {
            setPayload(JSON.stringify(d, null, 2));
            setNotice({ message: 'Configuration exported.', variant: 'success' });
          })
          .catch((e: Error) => setNotice({ message: e.message, variant: 'danger' }))}
        >
          {__('Export JSON', 'ncdlabs-site-access-policies')}
        </Button>
        <Button
          variant="secondary"
          disabled={!importUnlocked || !payload.trim()}
          title={!importUnlocked ? 'Requires Pro' : undefined}
          onClick={() => {
            if (!importUnlocked) return;
            try {
              const parsed = JSON.parse(payload) as Record<string, unknown>;
              void api('/import-export/import', { method: 'POST', body: JSON.stringify({ payload: parsed, mode: 'merge' }) })
                .then(() => setNotice({ message: 'Configuration imported.', variant: 'success' }))
                .catch((e: Error) => setNotice({ message: e.message, variant: 'danger' }));
            } catch {
              setNotice({ message: 'Enter valid JSON before importing.', variant: 'danger' });
            }
          }}
        >
          Import{!importUnlocked ? ' (Pro)' : ''}
        </Button>
      </div>
      {!importUnlocked ? <Upgrade edition="Pro" /> : null}
      <div className="wpapm-panel">
        <div className="wpapm-field">
          <label>{__('Configuration JSON', 'ncdlabs-site-access-policies')}</label>
          <textarea
            className="wpapm-code-block"
            rows={14}
            value={payload}
            readOnly={!importUnlocked}
            onChange={(e) => {
              if (!importUnlocked) return;
              setPayload(e.target.value);
            }}
          />
          {!importUnlocked ? (
            <p className="wpapm-field-hint">{__('Export works on Free. Importing a configuration requires Pro.', 'ncdlabs-site-access-policies')}</p>
          ) : null}
        </div>
      </div>
      <NoticeAlert notice={notice} onDismiss={() => setNotice(null)} />
    </>
  );
}

