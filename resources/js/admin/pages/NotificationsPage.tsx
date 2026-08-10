import { useEffect, useState } from 'react';
import { api } from '../lib/api';
import { PageHeader } from '../components/layout/PageHeader';
import { Upgrade } from '../components/feedback/Upgrade';
import { Button } from '../components/ui/Button';
import { hasFeature } from '../lib/features';
import { NoticeAlert, type Notice } from './shared/notice';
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

  useEffect(() => {
    api<Partial<typeof settings>>('/notifications').then((data) => setSettings((current) => ({ ...current, ...data })));
  }, []);

  const save = async () => {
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
        <div className="wpapm-field"><label>{__('Admin email', 'ncdlabs-site-access-policies')}</label><input type="email" value={settings.admin_email} onChange={(e) => setSettings((current) => ({ ...current, admin_email: e.target.value }))} /></div>
        <label className="wpapm-checkbox"><input type="checkbox" checked={settings.email_all} onChange={(e) => setSettings((current) => ({ ...current, email_all: e.target.checked }))} />{__('Email all events', 'ncdlabs-site-access-policies')}</label>
        {(['webhook_url', 'slack_webhook', 'teams_webhook', 'discord_webhook'] as const).map((key) => (
          <div className="wpapm-field" key={key}>
            <label>
              {key.split('_').map((part) => `${part.charAt(0).toUpperCase()}${part.slice(1)}`).join(' ')}
              {!advancedUnlocked ? ' (Pro)' : ''}
            </label>
            <input
              type="url"
              value={settings[key]}
              disabled={!advancedUnlocked}
              onChange={(e) => setSettings((current) => ({ ...current, [key]: e.target.value }))}
            />
          </div>
        ))}
        {!advancedUnlocked ? <Upgrade edition="Pro" /> : null}
        <Button onClick={() => void save()}>{__('Save', 'ncdlabs-site-access-policies')}</Button>
        <NoticeAlert notice={notice} onDismiss={() => setNotice(null)} />
      </div>
    </>
  );
}

