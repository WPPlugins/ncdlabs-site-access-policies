import { useEffect, useMemo, useState } from 'react';
import { api } from '../../lib/api';
import { CheckboxMultiSelect } from './CheckboxMultiSelect';
import { __ } from '../../lib/i18n';

export type SiteUser = {
  id: number;
  login: string;
  display_name: string;
  email: string;
};

type Props = {
  id?: string;
  label: string;
  value: number[];
  onChange: (ids: number[]) => void;
  hint?: string;
  validationError?: string;
  /** Exclude these user IDs from the list (e.g. already authorized). */
  excludeIds?: number[];
};

export function UserMultiSelect({ id, label, value, onChange, hint, validationError, excludeIds = [] }: Props) {
  const [users, setUsers] = useState<SiteUser[]>([]);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    let cancelled = false;
    api<SiteUser[]>('/site-users')
      .then((rows) => {
        if (!cancelled) setUsers(rows);
      })
      .catch((e: Error) => {
        if (!cancelled) setError(e.message);
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });
    return () => {
      cancelled = true;
    };
  }, []);

  const exclude = useMemo(() => new Set(excludeIds), [excludeIds]);
  const options = useMemo(
    () =>
      users
        .filter((u) => !exclude.has(u.id) || value.includes(u.id))
        .map((u) => ({
          value: String(u.id),
          title: u.display_name || u.login,
          meta: `@${u.login}${u.email ? ` · ${u.email}` : ''}`,
        })),
    [users, exclude, value]
  );

  return (
    <CheckboxMultiSelect
      id={id}
      label={label}
      options={options}
      value={value.map(String)}
      onChange={(values) => onChange(values.map((v) => Number(v)).filter((n) => Number.isInteger(n) && n > 0))}
      loading={loading}
      error={validationError || error}
      emptyMessage={__('No WordPress users found on this site.', 'ncdlabs-site-access-policies')}
      loadingMessage={__('Loading users…', 'ncdlabs-site-access-policies')}
      hint={hint}
    />
  );
}

type SingleProps = {
  id?: string;
  label?: string;
  value: string;
  onChange: (userId: string) => void;
  hint?: string;
  'aria-label'?: string;
};

/** Single user dropdown for forms that authorize or attach one user at a time. */
export function UserSelect({ id, label, value, onChange, hint, 'aria-label': ariaLabel }: SingleProps) {
  const [users, setUsers] = useState<SiteUser[]>([]);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    let cancelled = false;
    api<SiteUser[]>('/site-users')
      .then((rows) => {
        if (!cancelled) setUsers(rows);
      })
      .catch((e: Error) => {
        if (!cancelled) setError(e.message);
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });
    return () => {
      cancelled = true;
    };
  }, []);

  const control = (
    <select
      id={id}
      aria-label={ariaLabel || label || __('User', 'ncdlabs-site-access-policies')}
      value={value}
      disabled={loading}
      onChange={(e) => onChange(e.target.value)}
    >
      <option value="">{loading ? __('Loading users…', 'ncdlabs-site-access-policies') : __('Select a user…', 'ncdlabs-site-access-policies')}</option>
      {users.map((u) => (
        <option key={u.id} value={String(u.id)}>
          {u.display_name || u.login} (@{u.login})
        </option>
      ))}
    </select>
  );

  if (!label) {
    return (
      <>
        {control}
        {error ? <p className="wpapm-field-error">{error}</p> : null}
      </>
    );
  }

  return (
    <div className="wpapm-field">
      <label htmlFor={id}>{label}</label>
      {control}
      {error ? <p className="wpapm-field-error">{error}</p> : null}
      {hint ? <p className="wpapm-field-hint">{hint}</p> : null}
    </div>
  );
}
