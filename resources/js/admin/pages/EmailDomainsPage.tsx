import { useEffect, useState } from 'react';
import { api } from '../lib/api';
import { PageHeader } from '../components/layout/PageHeader';
import { Upgrade } from '../components/feedback/Upgrade';
import { Button } from '../components/ui/Button';
import { StatusBadge } from '../components/ui/StatusBadge';
import { hasFeature } from '../lib/features';
import { NoticeAlert, type Notice } from './shared/notice';
import { FieldError } from '../components/ui/FieldError';
import { emailDomainError, fieldClassName, hasFieldErrors, type FieldErrors } from '../lib/formValidation';
import { __ } from '../lib/i18n';

export function EmailDomainsPage() {
  const unlocked = hasFeature('email_domains');
  const [rows, setRows] = useState<Array<Record<string, unknown>>>([]);
  const [domain, setDomain] = useState('');
  const [mode, setMode] = useState('existing_only');
  const [defaultRole, setDefaultRole] = useState('subscriber');
  const [notice, setNotice] = useState<Notice | null>(null);
  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({});
  const load = async () => {
    try {
      setRows(await api<Array<Record<string, unknown>>>('/email-domains'));
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    }
  };

  useEffect(() => {
    if (unlocked) void load();
  }, [unlocked]);

  if (!unlocked) {
    return <><PageHeader title={__('Email Domains', 'ncdlabs-site-access-policies')} description={__('Authorize exact email domains (Pro).', 'ncdlabs-site-access-policies')} /><Upgrade edition="Pro" /></>;
  }

  const create = async () => {
    const domainErr = emailDomainError(domain);
    const next: FieldErrors = domainErr ? { domain: domainErr } : {};
    setFieldErrors(next);
    if (hasFieldErrors(next)) {
      return;
    }
    try {
      await api('/email-domains', { method: 'POST', body: JSON.stringify({ domain, mode, settings: { default_role: defaultRole } }) });
      setDomain('');
      setFieldErrors({});
      setNotice({ message: 'Email domain added.', variant: 'success' });
      await load();
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    }
  };

  return (
    <>
      <PageHeader title={__('Email Domains', 'ncdlabs-site-access-policies')} description={__('Manage exact-domain authorization and provisioning (Pro).', 'ncdlabs-site-access-policies')} />
      <div className="wpapm-panel">
        <div className={fieldClassName(fieldErrors.domain)}>
          <label htmlFor="wpapm-email-domain">{__('Domain', 'ncdlabs-site-access-policies')}</label>
          <input
            id="wpapm-email-domain"
            placeholder={__('example.org', 'ncdlabs-site-access-policies')}
            value={domain}
            onChange={(e) => {
              setDomain(e.target.value);
              setFieldErrors((prev) => ({ ...prev, domain: '' }));
            }}
            aria-invalid={Boolean(fieldErrors.domain)}
            aria-describedby={fieldErrors.domain ? 'wpapm-email-domain-error' : undefined}
          />
          <FieldError id="wpapm-email-domain-error">{fieldErrors.domain}</FieldError>
        </div>
        <div className="wpapm-field"><label htmlFor="wpapm-email-domain-mode">{__('Mode', 'ncdlabs-site-access-policies')}</label><select id="wpapm-email-domain-mode" value={mode} onChange={(e) => setMode(e.target.value)}><option value="existing_only">{__('Existing users only', 'ncdlabs-site-access-policies')}</option><option value="create">{__('Create users', 'ncdlabs-site-access-policies')}</option></select></div>
        <div className="wpapm-field"><label htmlFor="wpapm-email-domain-default-role">{__('Default role', 'ncdlabs-site-access-policies')}</label><input id="wpapm-email-domain-default-role" value={defaultRole} onChange={(e) => setDefaultRole(e.target.value)} /></div>
        <Button onClick={() => void create()}>{__('Add domain', 'ncdlabs-site-access-policies')}</Button>
        <NoticeAlert notice={notice} onDismiss={() => setNotice(null)} />
      </div>
      <div className="wpapm-panel"><table className="wpapm-table wpapm-table--responsive">
        <thead><tr><th>{__('Domain', 'ncdlabs-site-access-policies')}</th><th>{__('Mode', 'ncdlabs-site-access-policies')}</th><th>{__('Status', 'ncdlabs-site-access-policies')}</th><th>{__('Settings', 'ncdlabs-site-access-policies')}</th></tr></thead>
        <tbody>{rows.length === 0 ? <tr><td colSpan={4}>{__('No email domains configured.', 'ncdlabs-site-access-policies')}</td></tr> : rows.map((row) => (
          <tr key={String(row.id)}>
            <td data-label={__('Domain', 'ncdlabs-site-access-policies')}>{String(row.domain)}</td>
            <td data-label={__('Mode', 'ncdlabs-site-access-policies')}>{String(row.mode)}</td>
            <td data-label={__('Status', 'ncdlabs-site-access-policies')}><StatusBadge status={String(row.status ?? '—')} /></td>
            <td data-label={__('Settings', 'ncdlabs-site-access-policies')}>{JSON.stringify(row.settings ?? {})}</td>
          </tr>
        ))}</tbody>
      </table></div>
    </>
  );
}

