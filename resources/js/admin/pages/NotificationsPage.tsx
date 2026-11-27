import { useEffect, useState } from 'react';
import { api } from '../lib/api';
import { PageHeader } from '../components/layout/PageHeader';
import { Upgrade } from '../components/feedback/Upgrade';
import { Button } from '../components/ui/Button';
import { hasFeature } from '../lib/features';
import { NoticeAlert, type Notice } from './shared/notice';
import { FieldError } from '../components/ui/FieldError';
import { EditionBadge } from '../components/ui/EditionBadge';
import {
  fieldClassName,
  hasFieldErrors,
  optionalEmailError,
  optionalHttpUrlError,
  type FieldErrors,
} from '../lib/formValidation';
import { __ } from '../lib/i18n';

export function NotificationsPage() {
  const advancedUnlocked = hasFeature('advanced_notifications');
  const [settings, setSettings] = useState({
    admin_email: '',
    email_all: false,
    webhook_url: '',
    slack_webhook: '',
    teams_webhook: '',
    discord_webhook: '',
  });
  const [notice, setNotice] = useState<Notice | null>(null);
  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({});

  useEffect(() => {
    api<Partial<typeof settings>>('/notifications')
      .then((data) => setSettings((current) => ({ ...current, ...data })))
      .catch((e: Error) => setNotice({ message: e.message, variant: 'danger' }));
  }, []);

  const save = async () => {
    const next: FieldErrors = {};
    const emailErr = optionalEmailError(settings.admin_email);
    if (emailErr) next.admin_email = emailErr;
    if (advancedUnlocked) {
      for (const key of ['webhook_url', 'slack_webhook', 'teams_webhook', 'discord_webhook'] as const) {
        const urlErr = optionalHttpUrlError(settings[key]);
        if (urlErr) next[key] = urlErr;
      }
    }
    setFieldErrors(next);
    if (hasFieldErrors(next)) {
      return;
    }
    const payload = advancedUnlocked
      ? settings
      : { admin_email: settings.admin_email, email_all: settings.email_all };
    try {
      await api('/notifications', { method: 'POST', body: JSON.stringify(payload) });
      setNotice({ message: 'Settings saved.', variant: 'success' });
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    }
  };

  return (
    <>
      <PageHeader title={__('Notifications', 'ncdlabs-site-access-policies')} description={__('Basic admin email is free. Advanced channels are Pro.', 'ncdlabs-site-access-policies')} />
      <div className="wpapm-panel">
        <div className={fieldClassName(fieldErrors.admin_email)}>
          <label htmlFor="wpapm-admin-email">{__('Admin email', 'ncdlabs-site-access-policies')}</label>
          <input
            id="wpapm-admin-email"
            type="email"
            value={settings.admin_email}
            onChange={(e) => {
              setSettings((current) => ({ ...current, admin_email: e.target.value }));
              setFieldErrors((prev) => ({ ...prev, admin_email: '' }));
            }}
            aria-invalid={Boolean(fieldErrors.admin_email)}
            aria-describedby={fieldErrors.admin_email ? 'wpapm-admin-email-error' : undefined}
          />
          <FieldError id="wpapm-admin-email-error">{fieldErrors.admin_email}</FieldError>
        </div>
        <label className="wpapm-checkbox"><input type="checkbox" checked={settings.email_all} onChange={(e) => setSettings((current) => ({ ...current, email_all: e.target.checked }))} />{__('Email all events', 'ncdlabs-site-access-policies')}</label>
        {(['webhook_url', 'slack_webhook', 'teams_webhook', 'discord_webhook'] as const).map((key) => (
          <div className={fieldClassName(fieldErrors[key])} key={key}>
            <div className="wpapm-label-with-edition">
              <label htmlFor={`wpapm-${key}`}>
                {key.split('_').map((part) => `${part.charAt(0).toUpperCase()}${part.slice(1)}`).join(' ')}
              </label>
              {!advancedUnlocked ? <EditionBadge edition="pro" /> : null}
            </div>
            <input
              id={`wpapm-${key}`}
              type="url"
              value={settings[key]}
              disabled={!advancedUnlocked}
              onChange={(e) => {
                setSettings((current) => ({ ...current, [key]: e.target.value }));
                setFieldErrors((prev) => ({ ...prev, [key]: '' }));
              }}
              aria-invalid={Boolean(fieldErrors[key])}
              aria-describedby={fieldErrors[key] ? `wpapm-${key}-error` : undefined}
            />
            <FieldError id={`wpapm-${key}-error`}>{fieldErrors[key]}</FieldError>
          </div>
        ))}
        {!advancedUnlocked ? <Upgrade edition="Pro" /> : null}
        <Button onClick={() => void save()}>{__('Save', 'ncdlabs-site-access-policies')}</Button>
        <NoticeAlert notice={notice} onDismiss={() => setNotice(null)} />
      </div>
    </>
  );
}

