import { useEffect, useState } from 'react';
import { api } from '../lib/api';
import { PageHeader } from '../components/layout/PageHeader';
import { Upgrade } from '../components/feedback/Upgrade';
import { Button } from '../components/ui/Button';
import { hasAnyFeature, hasFeature } from '../lib/features';
import { NoticeAlert, type Notice } from './shared/notice';
import { FieldError } from '../components/ui/FieldError';
import { fieldClassName, hasFieldErrors, optionalHttpUrlError, type FieldErrors } from '../lib/formValidation';
import { __ } from '../lib/i18n';

export function EnterprisePage() {
  const unlocked = hasAnyFeature('identity_providers', 'scim', 'compliance', 'siem');
  const [providers, setProviders] = useState<Array<Record<string, unknown>>>([]);
  const [scim, setScim] = useState<Record<string, unknown> | null>(null);
  const [siemEndpoints, setSiemEndpoints] = useState('');
  const [notice, setNotice] = useState<Notice | null>(null);
  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({});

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
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.setTimeout(() => URL.revokeObjectURL(href), 1000);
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
    const invalid = endpoints.map((url) => optionalHttpUrlError(url)).find(Boolean) || '';
    const next: FieldErrors = invalid ? { siem: invalid } : {};
    setFieldErrors(next);
    if (hasFieldErrors(next)) {
      return;
    }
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
          title={__('Enterprise', 'ncdlabs-site-access-policies')}
          description={__('Identity providers, SCIM, SIEM, and compliance evidence.', 'ncdlabs-site-access-policies')}
        />
        <Upgrade edition="Enterprise" />
      </>
    );
  }

  return (
    <>
      <PageHeader
        title={__('Enterprise', 'ncdlabs-site-access-policies')}
        description={__('Identity providers, SCIM, SIEM forwarding, and compliance evidence.', 'ncdlabs-site-access-policies')}
        primaryAction={
          hasFeature('compliance') ? (
            <Button onClick={() => void downloadCompliance()}>{__('Download compliance evidence', 'ncdlabs-site-access-policies')}</Button>
          ) : undefined
        }
      />
      <NoticeAlert notice={notice} onDismiss={() => setNotice(null)} />
      {hasFeature('identity_providers') ? (
        <div className="wpapm-panel">
          <h3 className="wpapm-section-title">{__('Identity Providers', 'ncdlabs-site-access-policies')}</h3>
          <table className="wpapm-table wpapm-table--responsive">
            <thead>
              <tr>
                <th>{__('Provider', 'ncdlabs-site-access-policies')}</th>
                <th>{__('Type', 'ncdlabs-site-access-policies')}</th>
                <th>{__('Configured', 'ncdlabs-site-access-policies')}</th>
              </tr>
            </thead>
            <tbody>
              {providers.length === 0 ? (
                <tr>
                  <td colSpan={3}>{__('No identity providers configured yet.', 'ncdlabs-site-access-policies')}</td>
                </tr>
              ) : (
                providers.map((provider) => (
                  <tr key={String(provider.id)}>
                    <td data-label={__('Provider', 'ncdlabs-site-access-policies')}>{String(provider.label)}</td>
                    <td data-label={__('Type', 'ncdlabs-site-access-policies')}>{String(provider.type)}</td>
                    <td data-label={__('Configured', 'ncdlabs-site-access-policies')}>{provider.configured ? 'Yes' : 'No'}</td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      ) : null}
      {hasFeature('scim') ? (
        <div className="wpapm-panel">
          <h3 className="wpapm-section-title">{__('SCIM', 'ncdlabs-site-access-policies')}</h3>
          <pre className="wpapm-code-block">{JSON.stringify(scim, null, 2)}</pre>
        </div>
      ) : null}
      {hasFeature('siem') ? (
        <div className="wpapm-panel">
          <h3 className="wpapm-section-title">{__('SIEM Endpoints', 'ncdlabs-site-access-policies')}</h3>
          <p className="wpapm-field-hint">
            {__('Saving an endpoint enables forwarding of audit event type, severity, result, reason, policy ID, user ID, site URL, and timestamp to that endpoint. Leave the list empty to disable SIEM forwarding.', 'ncdlabs-site-access-policies')}
          </p>
          <div className={fieldClassName(fieldErrors.siem)}>
            <label htmlFor="wpapm-siem-endpoints">{__('Webhook URLs (one per line)', 'ncdlabs-site-access-policies')}</label>
            <textarea
              id="wpapm-siem-endpoints"
              className="wpapm-code-block"
              rows={6}
              value={siemEndpoints}
              onChange={(e) => {
                setSiemEndpoints(e.target.value);
                setFieldErrors((prev) => ({ ...prev, siem: '' }));
              }}
              aria-invalid={Boolean(fieldErrors.siem)}
              aria-describedby={fieldErrors.siem ? 'wpapm-siem-endpoints-error' : undefined}
            />
            <FieldError id="wpapm-siem-endpoints-error">{fieldErrors.siem}</FieldError>
          </div>
          <Button onClick={() => void saveSiem()}>{__('Save SIEM endpoints', 'ncdlabs-site-access-policies')}</Button>
        </div>
      ) : null}
    </>
  );
}

