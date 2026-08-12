import { useState } from 'react';
import { api } from '../lib/api';
import { PageHeader } from '../components/layout/PageHeader';
import { Upgrade } from '../components/feedback/Upgrade';
import { Button } from '../components/ui/Button';
import { hasFeature } from '../lib/features';
import { NoticeAlert, type Notice } from './shared/notice';
import { FieldError } from '../components/ui/FieldError';
import { EditionBadge } from '../components/ui/EditionBadge';
import { fieldClassName, hasFieldErrors, jsonObjectError, type FieldErrors } from '../lib/formValidation';
import { __ } from '../lib/i18n';

export function ImportExportPage() {
  const importUnlocked = hasFeature('full_import_export');
  const [payload, setPayload] = useState('');
  const [notice, setNotice] = useState<Notice | null>(null);
  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({});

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
          disabled={!importUnlocked}
          title={!importUnlocked ? 'Requires Pro' : undefined}
          onClick={() => {
            if (!importUnlocked) return;
            const jsonErr = jsonObjectError(payload, __('Configuration JSON', 'ncdlabs-site-access-policies'));
            const emptyErr = payload.trim() === '' ? __('Enter configuration JSON before importing.', 'ncdlabs-site-access-policies') : '';
            const next: FieldErrors = { payload: jsonErr || emptyErr };
            setFieldErrors(next);
            if (hasFieldErrors(next)) {
              return;
            }
            const parsed = JSON.parse(payload) as Record<string, unknown>;
            void api('/import-export/import', { method: 'POST', body: JSON.stringify({ payload: parsed, mode: 'merge' }) })
              .then(() => setNotice({ message: 'Configuration imported.', variant: 'success' }))
              .catch((e: Error) => setNotice({ message: e.message, variant: 'danger' }));
          }}
        >
          {__('Import', 'ncdlabs-site-access-policies')}
        </Button>
        {!importUnlocked ? <EditionBadge edition="pro" /> : null}
      </div>
      {!importUnlocked ? <Upgrade edition="Pro" /> : null}
      <div className="wpapm-panel">
        <div className={fieldClassName(fieldErrors.payload)}>
          <label htmlFor="wpapm-import-json">{__('Configuration JSON', 'ncdlabs-site-access-policies')}</label>
          <textarea
            id="wpapm-import-json"
            className="wpapm-code-block"
            rows={14}
            value={payload}
            readOnly={!importUnlocked}
            onChange={(e) => {
              if (!importUnlocked) return;
              setPayload(e.target.value);
              setFieldErrors((prev) => ({ ...prev, payload: '' }));
            }}
            aria-invalid={Boolean(fieldErrors.payload)}
            aria-describedby={fieldErrors.payload ? 'wpapm-import-json-error' : undefined}
          />
          <FieldError id="wpapm-import-json-error">{fieldErrors.payload}</FieldError>
          {!importUnlocked ? (
            <p className="wpapm-field-hint">{__('Export works on Free. Importing a configuration requires Pro.', 'ncdlabs-site-access-policies')}</p>
          ) : null}
        </div>
      </div>
      <NoticeAlert notice={notice} onDismiss={() => setNotice(null)} />
    </>
  );
}

