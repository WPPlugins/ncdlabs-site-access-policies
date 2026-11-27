import { useEffect, useState } from 'react';
import { api } from '../lib/api';
import { PageHeader } from '../components/layout/PageHeader';
import { Upgrade } from '../components/feedback/Upgrade';
import { Button } from '../components/ui/Button';
import { hasFeature } from '../lib/features';
import { NoticeAlert, type Notice } from './shared/notice';
import { FieldError } from '../components/ui/FieldError';
import { fieldClassName, hasFieldErrors, requiredText, type FieldErrors } from '../lib/formValidation';
import { __ } from '../lib/i18n';

export function AppearancePage() {
  const unlocked = hasFeature('appearance_profiles');
  const [rows, setRows] = useState<Array<Record<string, unknown>>>([]);
  const [profile, setProfile] = useState({
    name: '', login_title: '', welcome_text: '', denied_text: '', footer_text: '', support_contact: '',
  });
  const [notice, setNotice] = useState<Notice | null>(null);
  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({});
  const load = async () => {
    try {
      setRows(await api<Array<Record<string, unknown>>>('/appearance'));
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    }
  };
  useEffect(() => { void load(); }, []);

  const create = async () => {
    if (!unlocked) return;
    const nameErr = requiredText(profile.name, __('Enter a profile name.', 'ncdlabs-site-access-policies'));
    const next: FieldErrors = nameErr ? { name: nameErr } : {};
    setFieldErrors(next);
    if (hasFieldErrors(next)) {
      return;
    }
    const { name, ...config } = profile;
    try {
      await api('/appearance', { method: 'POST', body: JSON.stringify({ name, config }) });
      setProfile({ name: '', login_title: '', welcome_text: '', denied_text: '', footer_text: '', support_contact: '' });
      setFieldErrors({});
      setNotice({ message: 'Appearance profile created.', variant: 'success' });
      await load();
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    }
  };

  return (
    <>
      <PageHeader title={__('Appearance', 'ncdlabs-site-access-policies')} description={__('Login and denied-access presentation. Custom branding is Pro.', 'ncdlabs-site-access-policies')} />
      <div className="wpapm-panel">
        <table className="wpapm-table wpapm-table--responsive"><thead><tr><th>{__('Name', 'ncdlabs-site-access-policies')}</th><th>{__('Login title', 'ncdlabs-site-access-policies')}</th><th>{__('Welcome text', 'ncdlabs-site-access-policies')}</th><th>{__('Support contact', 'ncdlabs-site-access-policies')}</th></tr></thead>
          <tbody>{rows.length === 0 ? <tr><td colSpan={4}>{__('No appearance profiles yet.', 'ncdlabs-site-access-policies')}</td></tr> : rows.map((row) => {
            const config = (row.config || {}) as Record<string, unknown>;
            return <tr key={String(row.id)}><td>{String(row.name)}</td><td>{String(config.login_title ?? '—')}</td><td>{String(config.welcome_text ?? '—')}</td><td>{String(config.support_contact ?? '—')}</td></tr>;
          })}</tbody>
        </table>
      </div>
      {unlocked ? (
        <div className="wpapm-panel">
          <h3 className="wpapm-section-title">{__('Create Profile', 'ncdlabs-site-access-policies')}</h3>
          {Object.entries(profile).map(([key, value]) => (
            <div className={fieldClassName(key === 'name' ? fieldErrors.name : undefined)} key={key}>
              <label htmlFor={`wpapm-appearance-${key}`}>{key.split('_').map((part) => `${part.charAt(0).toUpperCase()}${part.slice(1)}`).join(' ')}</label>
              {key.endsWith('_text') ? (
                <textarea
                  id={`wpapm-appearance-${key}`}
                  value={value}
                  onChange={(e) => setProfile((current) => ({ ...current, [key]: e.target.value }))}
                />
              ) : (
                <input
                  id={`wpapm-appearance-${key}`}
                  value={value}
                  onChange={(e) => {
                    setProfile((current) => ({ ...current, [key]: e.target.value }));
                    if (key === 'name') setFieldErrors((prev) => ({ ...prev, name: '' }));
                  }}
                  aria-invalid={key === 'name' && Boolean(fieldErrors.name)}
                  aria-describedby={key === 'name' && fieldErrors.name ? 'wpapm-appearance-name-error' : undefined}
                />
              )}
              {key === 'name' ? <FieldError id="wpapm-appearance-name-error">{fieldErrors.name}</FieldError> : null}
            </div>
          ))}
          <Button onClick={() => void create()}>{__('Create Profile', 'ncdlabs-site-access-policies')}</Button>
          <NoticeAlert notice={notice} onDismiss={() => setNotice(null)} />
        </div>
      ) : (
        <Upgrade edition="Pro" />
      )}
    </>
  );
}

