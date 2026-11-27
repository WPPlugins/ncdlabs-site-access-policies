import { useEffect, useMemo, useState } from 'react';
import { api } from '../../lib/api';
import { __ } from '../../lib/i18n';
import { CheckboxMultiSelect } from './CheckboxMultiSelect';

export type SiteRole = {
  id: string;
  label: string;
};

type Props = {
  id?: string;
  label: string;
  value: string[];
  onChange: (roles: string[]) => void;
  hint?: string;
  validationError?: string;
};

export function RoleMultiSelect({ id, label, value, onChange, hint, validationError }: Props) {
  const [roles, setRoles] = useState<SiteRole[]>([]);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    let cancelled = false;
    api<SiteRole[]>('/site-roles')
      .then((rows) => {
        if (!cancelled) setRoles(rows);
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

  const options = useMemo(
    () =>
      roles.map((r) => ({
        value: r.id,
        title: r.label,
        meta: r.id,
      })),
    [roles]
  );

  return (
    <CheckboxMultiSelect
      id={id}
      label={label}
      options={options}
      value={value}
      onChange={onChange}
      loading={loading}
      error={validationError || error}
      emptyMessage={__('No WordPress roles found.', 'ncdlabs-site-access-policies')}
      loadingMessage={__('Loading roles…', 'ncdlabs-site-access-policies')}
      hint={hint}
    />
  );
}

type SingleProps = {
  id?: string;
  label?: string;
  value: string;
  onChange: (role: string) => void;
  'aria-label'?: string;
};

export function RoleSelect({ id, label, value, onChange, 'aria-label': ariaLabel }: SingleProps) {
  const [roles, setRoles] = useState<SiteRole[]>([]);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    let cancelled = false;
    api<SiteRole[]>('/site-roles')
      .then((rows) => {
        if (!cancelled) setRoles(rows);
      })
      .catch(() => {
        if (!cancelled) setRoles([]);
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
      aria-label={ariaLabel || label}
      value={value}
      disabled={loading}
      onChange={(e) => onChange(e.target.value)}
    >
      <option value="">{loading ? __('Loading roles…', 'ncdlabs-site-access-policies') : __('Select a role…', 'ncdlabs-site-access-policies')}</option>
      {roles.map((r) => (
        <option key={r.id} value={r.id}>
          {r.label} ({r.id})
        </option>
      ))}
    </select>
  );

  if (!label) return control;

  return (
    <div className="wpapm-field">
      <label htmlFor={id}>{label}</label>
      {control}
    </div>
  );
}
