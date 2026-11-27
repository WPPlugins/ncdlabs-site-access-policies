import { useEffect, useState } from 'react';
import { api } from '../lib/api';
import { PageHeader } from '../components/layout/PageHeader';
import { Upgrade } from '../components/feedback/Upgrade';
import { Button } from '../components/ui/Button';
import { StatusBadge } from '../components/ui/StatusBadge';
import { UserSelect } from '../components/ui/UserMultiSelect';
import { RoleSelect } from '../components/ui/RoleMultiSelect';
import { hasFeature } from '../lib/features';
import { NoticeAlert, type Notice } from './shared/notice';
import { FieldError } from '../components/ui/FieldError';
import { fieldClassName, hasFieldErrors, requiredText, type FieldErrors } from '../lib/formValidation';
import { __, sprintf } from '../lib/i18n';

export function AccessGroupsPage() {
  const unlocked = hasFeature('access_groups');
  const [rows, setRows] = useState<Array<Record<string, unknown>>>([]);
  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [members, setMembers] = useState<Array<{ type: string; value: string }>>([{ type: 'user', value: '' }]);
  const [notice, setNotice] = useState<Notice | null>(null);
  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({});

  const load = async () => {
    try {
      setRows(await api<Array<Record<string, unknown>>>('/access-groups'));
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    }
  };
  useEffect(() => {
    if (unlocked) void load();
  }, [unlocked]);

  if (!unlocked) {
    return (
      <>
        <PageHeader title={__('Access Groups', 'ncdlabs-site-access-policies')} description={__('Reusable authorization collections (Pro).', 'ncdlabs-site-access-policies')} />
        <Upgrade edition="Pro" />
      </>
    );
  }

  const create = async () => {
    const nameErr = requiredText(name, __('Enter an Access Group name.', 'ncdlabs-site-access-policies'));
    const next: FieldErrors = nameErr ? { name: nameErr } : {};
    setFieldErrors(next);
    if (hasFieldErrors(next)) {
      return;
    }
    try {
      await api('/access-groups', {
        method: 'POST',
        body: JSON.stringify({ name, description, members: members.filter((member) => member.value.trim()) }),
      });
      setName('');
      setDescription('');
      setMembers([{ type: 'user', value: '' }]);
      setFieldErrors({});
      setNotice({ message: 'Access group created.', variant: 'success' });
      await load();
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    }
  };

  return (
    <>
      <PageHeader title={__('Access Groups', 'ncdlabs-site-access-policies')} description={__('Reusable authorization collections (Pro).', 'ncdlabs-site-access-policies')} />
      <div className="wpapm-panel">
        <div className={fieldClassName(fieldErrors.name)}>
          <label htmlFor="wpapm-group-name">{__('Name', 'ncdlabs-site-access-policies')}</label>
          <input
            id="wpapm-group-name"
            value={name}
            onChange={(e) => {
              setName(e.target.value);
              setFieldErrors((prev) => ({ ...prev, name: '' }));
            }}
            aria-invalid={Boolean(fieldErrors.name)}
            aria-describedby={fieldErrors.name ? 'wpapm-group-name-error' : undefined}
          />
          <FieldError id="wpapm-group-name-error">{fieldErrors.name}</FieldError>
        </div>
        <div className="wpapm-field"><label>{__('Description', 'ncdlabs-site-access-policies')}</label><textarea value={description} onChange={(e) => setDescription(e.target.value)} /></div>
        <h3 className="wpapm-section-title">{__('Members', 'ncdlabs-site-access-policies')}</h3>
        {members.map((member, index) => (
          <div className="wpapm-actions wpapm-access-group-member" key={index}>
            <select
              aria-label={sprintf(__('Member %d type', 'ncdlabs-site-access-policies'), index + 1)}
              value={member.type}
              onChange={(e) =>
                setMembers((current) =>
                  current.map((item, itemIndex) =>
                    itemIndex === index ? { ...item, type: e.target.value, value: '' } : item
                  )
                )
              }
            >
              <option value="user">{__('User', 'ncdlabs-site-access-policies')}</option>
              <option value="role">{__('Role', 'ncdlabs-site-access-policies')}</option>
              <option value="capability">{__('Capability', 'ncdlabs-site-access-policies')}</option>
              <option value="email_domain">{__('Email domain', 'ncdlabs-site-access-policies')}</option>
            </select>
            {member.type === 'user' ? (
              <UserSelect
                id={`wpapm-group-member-user-${index}`}
                aria-label={sprintf(__('Member %d user', 'ncdlabs-site-access-policies'), index + 1)}
                value={member.value}
                onChange={(userId) =>
                  setMembers((current) =>
                    current.map((item, itemIndex) =>
                      itemIndex === index ? { ...item, value: userId } : item
                    )
                  )
                }
              />
            ) : null}
            {member.type === 'role' ? (
              <RoleSelect
                id={`wpapm-group-member-role-${index}`}
                aria-label={sprintf(__('Member %d role', 'ncdlabs-site-access-policies'), index + 1)}
                value={member.value}
                onChange={(role) =>
                  setMembers((current) =>
                    current.map((item, itemIndex) =>
                      itemIndex === index ? { ...item, value: role } : item
                    )
                  )
                }
              />
            ) : null}
            {member.type === 'capability' || member.type === 'email_domain' ? (
              <input
                value={member.value}
                aria-label={sprintf(__('Member %d value', 'ncdlabs-site-access-policies'), index + 1)}
                placeholder={member.type === 'email_domain' ? 'example.com' : 'edit_posts'}
                onChange={(e) =>
                  setMembers((current) =>
                    current.map((item, itemIndex) =>
                      itemIndex === index ? { ...item, value: e.target.value } : item
                    )
                  )
                }
              />
            ) : null}
            {members.length > 1 ? (
              <Button
                variant="secondary"
                size="compact"
                onClick={() => setMembers((current) => current.filter((_, itemIndex) => itemIndex !== index))}
              >
                {__('Remove', 'ncdlabs-site-access-policies')}
              </Button>
            ) : null}
          </div>
        ))}
        <div className="wpapm-actions">
          <Button variant="secondary" onClick={() => setMembers((current) => [...current, { type: 'user', value: '' }])}>{__('Add member', 'ncdlabs-site-access-policies')}</Button>
          <Button onClick={() => void create()}>{__('Create group', 'ncdlabs-site-access-policies')}</Button>
        </div>
        <NoticeAlert notice={notice} onDismiss={() => setNotice(null)} />
      </div>
      <div className="wpapm-panel">
        <table className="wpapm-table wpapm-table--responsive">
          <thead><tr><th>{__('Name', 'ncdlabs-site-access-policies')}</th><th>{__('Description', 'ncdlabs-site-access-policies')}</th><th>{__('Status', 'ncdlabs-site-access-policies')}</th><th>{__('Members', 'ncdlabs-site-access-policies')}</th></tr></thead>
          <tbody>
            {rows.length === 0 ? <tr><td colSpan={4}>{__('No access groups yet.', 'ncdlabs-site-access-policies')}</td></tr> : rows.map((row) => (
              <tr key={String(row.id)}>
                <td data-label={__('Name', 'ncdlabs-site-access-policies')}>{String(row.name)}</td>
                <td data-label={__('Description', 'ncdlabs-site-access-policies')}>{String(row.description || '—')}</td>
                <td data-label={__('Status', 'ncdlabs-site-access-policies')}><StatusBadge status={String(row.status ?? '—')} /></td>
                <td data-label={__('Members', 'ncdlabs-site-access-policies')}>{Array.isArray(row.members) ? row.members.map((member) => `${String((member as { type: unknown }).type)}: ${String((member as { value: unknown }).value)}`).join(', ') : '—'}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </>
  );
}

