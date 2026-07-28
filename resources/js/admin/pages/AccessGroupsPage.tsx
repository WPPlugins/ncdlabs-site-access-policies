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

export function AccessGroupsPage() {
  const unlocked = hasFeature('access_groups');
  const [rows, setRows] = useState<Array<Record<string, unknown>>>([]);
  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [members, setMembers] = useState<Array<{ type: string; value: string }>>([{ type: 'user', value: '' }]);
  const [notice, setNotice] = useState<Notice | null>(null);

  const load = () => api<Array<Record<string, unknown>>>('/access-groups').then(setRows);
  useEffect(() => {
    if (unlocked) void load();
  }, [unlocked]);

  if (!unlocked) {
    return (
      <>
        <PageHeader title="Access Groups" description="Reusable authorization collections (Pro)." />
        <Upgrade edition="Pro" />
      </>
    );
  }

  const create = async () => {
    try {
      await api('/access-groups', {
        method: 'POST',
        body: JSON.stringify({ name, description, members: members.filter((member) => member.value.trim()) }),
      });
      setName('');
      setDescription('');
      setMembers([{ type: 'user', value: '' }]);
      setNotice({ message: 'Access group created.', variant: 'success' });
      await load();
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    }
  };

  return (
    <>
      <PageHeader title="Access Groups" description="Reusable authorization collections (Pro)." />
      <div className="wpapm-panel">
        <div className="wpapm-field"><label>Name</label><input value={name} onChange={(e) => setName(e.target.value)} /></div>
        <div className="wpapm-field"><label>Description</label><textarea value={description} onChange={(e) => setDescription(e.target.value)} /></div>
        <h3 className="wpapm-section-title">Members</h3>
        {members.map((member, index) => (
          <div className="wpapm-actions wpapm-access-group-member" key={index}>
            <select
              aria-label={`Member ${index + 1} type`}
              value={member.type}
              onChange={(e) =>
                setMembers((current) =>
                  current.map((item, itemIndex) =>
                    itemIndex === index ? { ...item, type: e.target.value, value: '' } : item
                  )
                )
              }
            >
              <option value="user">User</option>
              <option value="role">Role</option>
              <option value="capability">Capability</option>
              <option value="email_domain">Email domain</option>
            </select>
            {member.type === 'user' ? (
              <UserSelect
                id={`wpapm-group-member-user-${index}`}
                aria-label={`Member ${index + 1} user`}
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
                aria-label={`Member ${index + 1} role`}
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
                aria-label={`Member ${index + 1} value`}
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
                Remove
              </Button>
            ) : null}
          </div>
        ))}
        <div className="wpapm-actions">
          <Button variant="secondary" onClick={() => setMembers((current) => [...current, { type: 'user', value: '' }])}>Add member</Button>
          <Button disabled={!name.trim()} onClick={() => void create()}>Create group</Button>
        </div>
        <NoticeAlert notice={notice} onDismiss={() => setNotice(null)} />
      </div>
      <div className="wpapm-panel">
        <table className="wpapm-table wpapm-table--responsive">
          <thead><tr><th>Name</th><th>Description</th><th>Status</th><th>Members</th></tr></thead>
          <tbody>
            {rows.length === 0 ? <tr><td colSpan={4}>No access groups yet.</td></tr> : rows.map((row) => (
              <tr key={String(row.id)}>
                <td data-label="Name">{String(row.name)}</td>
                <td data-label="Description">{String(row.description || '—')}</td>
                <td data-label="Status"><StatusBadge status={String(row.status ?? '—')} /></td>
                <td data-label="Members">{Array.isArray(row.members) ? row.members.map((member) => `${String((member as { type: unknown }).type)}: ${String((member as { value: unknown }).value)}`).join(', ') : '—'}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </>
  );
}

