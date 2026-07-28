import { useEffect, useMemo, useState } from 'react';
import { api } from '../../lib/api';
import { CheckboxMultiSelect } from './CheckboxMultiSelect';

export type AccessGroupOption = {
  id: number;
  name: string;
  description?: string;
  status?: string;
};

type Props = {
  id?: string;
  label: string;
  value: number[];
  onChange: (ids: number[]) => void;
  hint?: string;
};

export function AccessGroupMultiSelect({ id, label, value, onChange, hint }: Props) {
  const [groups, setGroups] = useState<AccessGroupOption[]>([]);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    let cancelled = false;
    api<AccessGroupOption[]>('/access-groups')
      .then((rows) => {
        if (!cancelled) setGroups(rows);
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
      groups.map((g) => ({
        value: String(g.id),
        title: g.name,
        meta: g.description || g.status || undefined,
      })),
    [groups]
  );

  return (
    <CheckboxMultiSelect
      id={id}
      label={label}
      options={options}
      value={value.map(String)}
      onChange={(values) => onChange(values.map((v) => Number(v)).filter((n) => Number.isInteger(n) && n > 0))}
      loading={loading}
      error={error}
      emptyMessage="No access groups found. Create one under Access Groups (Pro)."
      loadingMessage="Loading access groups…"
      hint={hint}
    />
  );
}
