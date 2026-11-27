import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { api } from '../lib/api';
import { PageHeader } from '../components/layout/PageHeader';
import { Alert } from '../components/feedback/Alert';
import { TableSkeleton } from '../components/feedback/Skeleton';
import { Button } from '../components/ui/Button';
import { StatusBadge } from '../components/ui/StatusBadge';
import { ConfirmDialog } from '../components/overlays/ConfirmDialog';
import { Dialog } from '../components/overlays/Dialog';
import { __, sprintf } from '../lib/i18n';

type Policy = {
  id: number;
  name: string;
  status: string;
  scope_type: string;
  scope_value: string;
  is_default: boolean;
  sort_order: number;
  reenable_at?: string | null;
  reenable_status?: string | null;
};

function policyIsActive(status: string): boolean {
  return status === 'enabled' || status === 'observe-only';
}

function policyCanBeDeleted(policy: Policy): boolean {
  return !policy.is_default && !policyIsActive(policy.status);
}

function formatReenableWhen(reenableAt?: string | null): string {
  if (!reenableAt) {
    return '';
  }
  const ts = Date.parse(reenableAt);
  if (Number.isNaN(ts)) {
    return reenableAt;
  }
  const minutes = Math.max(0, Math.round((ts - Date.now()) / 60000));
  if (minutes <= 0) {
    return __('Re-enabling now', 'ncdlabs-site-access-policies');
  }
  if (minutes === 1) {
    return __('Re-enables in 1 minute', 'ncdlabs-site-access-policies');
  }

  return sprintf(
    /* translators: %d: minutes until re-enable */
    __('Re-enables in %d minutes', 'ncdlabs-site-access-policies'),
    minutes
  );
}

export function PoliciesPage() {
  const navigate = useNavigate();
  const [policies, setPolicies] = useState<Policy[] | null>(null);
  const [loadError, setLoadError] = useState('');
  const [actionError, setActionError] = useState('');
  const [busyId, setBusyId] = useState<number | null>(null);
  const [pendingDelete, setPendingDelete] = useState<Policy | null>(null);
  const [pendingDisable, setPendingDisable] = useState<Policy | null>(null);
  const [pendingPermanentConfirm, setPendingPermanentConfirm] = useState<Policy | null>(null);
  const [analysis, setAnalysis] = useState<{ errors: unknown[]; warnings: unknown[] } | null>(null);
  const [draggedId, setDraggedId] = useState<number | null>(null);

  const [disableMode, setDisableMode] = useState<'timed' | 'permanent'>('timed');
  const [disableMinutes, setDisableMinutes] = useState(5);
  const [disableError, setDisableError] = useState('');

  const load = () => {
    setLoadError('');
    api<Policy[]>('/policies')
      .then(setPolicies)
      .catch((e: Error) => {
        setPolicies([]);
        setLoadError(e.message || 'Unable to load policies.');
      });
    api<{ errors: unknown[]; warnings: unknown[] }>('/analyze')
      .then(setAnalysis)
      .catch(() => setAnalysis(null));
  };

  useEffect(load, []);

  const reorder = async (ids: number[]) => {
    if (!policies) return;
    const byId = new Map(policies.map((policy) => [policy.id, policy]));
    const defaultPolicies = policies.filter((policy) => policy.is_default);
    setPolicies([
      ...ids.map((policyId) => byId.get(policyId)).filter((policy): policy is Policy => Boolean(policy)),
      ...defaultPolicies,
    ]);
    try {
      await api('/policies/reorder', { method: 'POST', body: JSON.stringify({ ids }) });
      load();
    } catch (e) {
      setActionError((e as Error).message || 'Unable to reorder policies.');
      load();
    }
  };

  const move = async (id: number, dir: -1 | 1) => {
    if (!policies) return;
    const ids = policies.filter((p) => !p.is_default).map((p) => p.id);
    const idx = ids.indexOf(id);
    const swap = idx + dir;
    if (idx < 0 || swap < 0 || swap >= ids.length) return;
    const next = [...ids];
    [next[idx], next[swap]] = [next[swap], next[idx]];
    await reorder(next);
  };

  const drop = async (targetId: number) => {
    if (!policies || draggedId === null || draggedId === targetId) return;
    const ids = policies.filter((policy) => !policy.is_default).map((policy) => policy.id);
    const from = ids.indexOf(draggedId);
    const to = ids.indexOf(targetId);
    if (from < 0 || to < 0) return;
    ids.splice(from, 1);
    ids.splice(to, 0, draggedId);
    setDraggedId(null);
    await reorder(ids);
  };

  const openDisableDialog = (policy: Policy) => {
    setActionError('');
    setDisableMode('timed');
    setDisableMinutes(5);
    setDisableError('');
    setPendingDisable(policy);
  };

  const confirmDisable = async () => {
    if (!pendingDisable) {
      return;
    }
    const isPermanent = disableMode === 'permanent' || disableMinutes === 0;
    if (isPermanent) {
      setPendingPermanentConfirm(pendingDisable);
      setPendingDisable(null);
      return;
    }
    await applyDisable(pendingDisable, disableMinutes);
  };

  const confirmPermanent = async () => {
    if (!pendingPermanentConfirm) {
      return;
    }
    await applyDisable(pendingPermanentConfirm, 0);
    setPendingPermanentConfirm(null);
  };

  const applyDisable = async (policy: Policy, minutes: number) => {
    setActionError('');
    setBusyId(policy.id);
    try {
      const updated = await api<Policy>(`/policies/${policy.id}`, {
        method: 'PUT',
        body: JSON.stringify({
          status: 'disabled',
          disable_minutes: minutes,
          change_notes: minutes === 0
            ? 'Disabled permanently from policy list'
            : `Timed disable for ${minutes} minutes from policy list`,
        }),
      });
      setPolicies((current) =>
        current
          ? current.map((row) => (row.id === policy.id ? { ...row, ...updated } : row))
          : current,
      );
      api<{ errors: unknown[]; warnings: unknown[] }>('/analyze')
        .then(setAnalysis)
        .catch(() => setAnalysis(null));
    } catch (e) {
      setActionError(e instanceof Error ? e.message : __('Unable to update policy status.', 'ncdlabs-site-access-policies'));
    } finally {
      setBusyId(null);
      setPendingDisable(null);
    }
  };

  const toggleStatus = async (policy: Policy) => {
    if (policyIsActive(policy.status)) {
      openDisableDialog(policy);
      return;
    }
    setActionError('');
    setBusyId(policy.id);
    try {
      const updated = await api<Policy>(`/policies/${policy.id}`, {
        method: 'PUT',
        body: JSON.stringify({
          status: 'enabled',
          change_notes: 'Enabled from policy list',
        }),
      });
      setPolicies((current) =>
        current
          ? current.map((row) => (row.id === policy.id ? { ...row, ...updated } : row))
          : current,
      );
      api<{ errors: unknown[]; warnings: unknown[] }>('/analyze')
        .then(setAnalysis)
        .catch(() => setAnalysis(null));
    } catch (e) {
      setActionError(e instanceof Error ? e.message : __('Unable to update policy status.', 'ncdlabs-site-access-policies'));
    } finally {
      setBusyId(null);
    }
  };

  const confirmDelete = async () => {
    if (!pendingDelete || !policyCanBeDeleted(pendingDelete)) {
      setPendingDelete(null);
      setActionError(__('Disable this policy before deleting it.', 'ncdlabs-site-access-policies'));
      return;
    }
    setActionError('');
    setBusyId(pendingDelete.id);
    try {
      await api(`/policies/${pendingDelete.id}`, { method: 'DELETE' });
      const deletedId = pendingDelete.id;
      setPendingDelete(null);
      setPolicies((current) => (current ? current.filter((row) => row.id !== deletedId) : current));
      api<{ errors: unknown[]; warnings: unknown[] }>('/analyze')
        .then(setAnalysis)
        .catch(() => setAnalysis(null));
    } catch (e) {
      setActionError(e instanceof Error ? e.message : __('Unable to delete policy.', 'ncdlabs-site-access-policies'));
    } finally {
      setBusyId(null);
    }
  };

  return (
    <>
      <PageHeader
        title={__('Policies', 'ncdlabs-site-access-policies')}
        description={__('Policies are checked in order — the first match wins. Each one defines what is protected, how people sign in, who may access, and what happens afterward.', 'ncdlabs-site-access-policies')}
        help={__('Policies are evaluated top to bottom. The first matching scope wins. Default Policy stays last.', 'ncdlabs-site-access-policies')}
        primaryAction={<Button onClick={() => navigate('/policies/new')}>{__('Policy wizard', 'ncdlabs-site-access-policies')}</Button>}
      />

      {loadError ? (
        <Alert variant="danger" title={__('Unable to load policies', 'ncdlabs-site-access-policies')}>
          {loadError}
        </Alert>
      ) : null}

      {actionError ? (
        <Alert variant="danger" title={__('Unable to complete action', 'ncdlabs-site-access-policies')}>
          {actionError}
        </Alert>
      ) : null}

      {analysis && (analysis.errors.length > 0 || analysis.warnings.length > 0) ? (
        <Alert variant={analysis.errors.length > 0 ? 'danger' : 'warning'} title={__('Policy analyzer', 'ncdlabs-site-access-policies')}>
          {analysis.errors.length} errors · {analysis.warnings.length} warnings
        </Alert>
      ) : null}

      <div className="wpapm-panel">
        {!policies ? (
          <TableSkeleton rows={5} />
        ) : (
          <table className="wpapm-table wpapm-table--responsive">
            <thead>
              <tr>
                <th>{__('Order', 'ncdlabs-site-access-policies')}</th>
                <th>{__('Name', 'ncdlabs-site-access-policies')}</th>
                <th>{__('Scope', 'ncdlabs-site-access-policies')}</th>
                <th>{__('Status', 'ncdlabs-site-access-policies')}</th>
                <th>{__('Actions', 'ncdlabs-site-access-policies')}</th>
              </tr>
            </thead>
            <tbody>
              {policies.map((p) => (
                <tr
                  key={p.id}
                  draggable={!p.is_default}
                  onDragStart={() => setDraggedId(p.id)}
                  onDragOver={(e) => e.preventDefault()}
                  onDrop={() => void drop(p.id)}
                >
                  <td data-label={__('Order', 'ncdlabs-site-access-policies')}>{p.is_default ? '—' : p.sort_order}</td>
                  <td data-label={__('Name', 'ncdlabs-site-access-policies')}>
                    <Link to={`/policies/${p.id}`}>{p.name}</Link>{' '}
                    {p.is_default ? <span className="wpapm-badge">{__('Default', 'ncdlabs-site-access-policies')}</span> : null}
                  </td>
                  <td data-label={__('Scope', 'ncdlabs-site-access-policies')}>
                    {p.scope_type}
                    {p.scope_value ? `: ${p.scope_value}` : ''}
                  </td>
                  <td data-label={__('Status', 'ncdlabs-site-access-policies')}>
                    <StatusBadge status={p.status} />
                    {(() => {
                      const when = formatReenableWhen(p.reenable_at);
                      return when ? <div className="wpapm-field-hint">{when}</div> : null;
                    })()}
                  </td>
                  <td data-label={__('Actions', 'ncdlabs-site-access-policies')}>
                    {!p.is_default ? (
                      <div className="wpapm-actions">
                        <Button
                          variant="secondary"
                          size="compact"
                          loading={busyId === p.id}
                          disabled={busyId !== null}
                          onClick={() => void toggleStatus(p)}
                        >
                          {policyIsActive(p.status)
                            ? __('Disable', 'ncdlabs-site-access-policies')
                            : __('Enable', 'ncdlabs-site-access-policies')}
                        </Button>
                        <Button variant="secondary" size="compact" disabled={busyId !== null} onClick={() => void move(p.id, -1)}>
                          {__('Up', 'ncdlabs-site-access-policies')}
                        </Button>
                        <Button variant="secondary" size="compact" disabled={busyId !== null} onClick={() => void move(p.id, 1)}>
                          {__('Down', 'ncdlabs-site-access-policies')}
                        </Button>
                        <Button
                          variant="link"
                          size="compact"
                          disabled={busyId !== null || !policyCanBeDeleted(p)}
                          title={
                            policyCanBeDeleted(p)
                              ? undefined
                              : __('Disable this policy before deleting it.', 'ncdlabs-site-access-policies')
                          }
                          onClick={() => setPendingDelete(p)}
                        >
                          {__('Delete', 'ncdlabs-site-access-policies')}
                        </Button>
                      </div>
                    ) : (
                      <span className="wpapm-field-hint">{__('Fixed last', 'ncdlabs-site-access-policies')}</span>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </div>
      <ConfirmDialog
        open={pendingDelete !== null}
        title={__('Delete policy?', 'ncdlabs-site-access-policies')}
        confirmLabel={__('Delete policy', 'ncdlabs-site-access-policies')}
        busy={busyId !== null}
        onConfirm={() => void confirmDelete()}
        onClose={() => {
          if (busyId === null) {
            setPendingDelete(null);
          }
        }}
      >
        <p>
          {sprintf(
            /* translators: %s: policy name */
            __('“%s” will be permanently deleted. This cannot be undone.', 'ncdlabs-site-access-policies'),
            pendingDelete?.name ?? ''
          )}
        </p>
      </ConfirmDialog>
      <Dialog
        open={pendingDisable !== null}
        title={__('Disable policy', 'ncdlabs-site-access-policies')}
        onClose={() => {
          if (busyId === null) {
            setPendingDisable(null);
            setDisableError('');
          }
        }}
        size="sm"
        footer={
          <div className="wpapm-actions wpapm-actions--dialog wpapm-actions--spread">
            <Button
              variant="secondary"
              onClick={() => {
                setPendingDisable(null);
                setDisableError('');
              }}
              disabled={busyId !== null}
            >
              {__('Cancel', 'ncdlabs-site-access-policies')}
            </Button>
            <Button
              variant="danger"
              loading={busyId !== null}
              onClick={() => void confirmDisable()}
            >
              {disableMinutes === 0
                ? __('Disable permanently', 'ncdlabs-site-access-policies')
                : __('Disable for timed period', 'ncdlabs-site-access-policies')}
            </Button>
          </div>
        }
      >
        {pendingDisable ? (
          <div className="wpapm-field">
            <fieldset className="wpapm-field">
              <legend>{__('How should this policy be disabled?', 'ncdlabs-site-access-policies')}</legend>
              <div className="wpapm-radio-stack">
                <label className="wpapm-radio">
                  <input
                    type="radio"
                    name="disable-mode"
                    value="timed"
                    checked={disableMode === 'timed'}
                    onChange={() => setDisableMode('timed')}
                  />
                  {__('Re-enable after a delay', 'ncdlabs-site-access-policies')}
                </label>
                <label className="wpapm-radio">
                  <input
                    type="radio"
                    name="disable-mode"
                    value="permanent"
                    checked={disableMode === 'permanent'}
                    onChange={() => setDisableMode('permanent')}
                  />
                  {__('Disable permanently', 'ncdlabs-site-access-policies')}
                </label>
              </div>
            </fieldset>
            {disableMode === 'timed' ? (
              <div className="wpapm-field wpapm-field--narrow">
                <label htmlFor="disable-minutes">
                  {__('Minutes until re-enable', 'ncdlabs-site-access-policies')}
                </label>
                <input
                  id="disable-minutes"
                  className="wpapm-input"
                  type="number"
                  min={0}
                  step={1}
                  value={disableMinutes}
                  onChange={(e) => setDisableMinutes(Number.parseInt(e.target.value, 10) || 0)}
                />
                <p className="wpapm-field-hint">
                  {__('Default is 5 minutes. Enter 0 to disable permanently until you re-enable it.', 'ncdlabs-site-access-policies')}
                </p>
              </div>
            ) : (
              <p className="wpapm-field-hint">
                {__('This will keep the policy off until you enable it again. Confirm when you are ready.', 'ncdlabs-site-access-policies')}
              </p>
            )}
            {disableError ? (
              <p className="wpapm-field-error" role="alert">
                {disableError}
              </p>
            ) : null}
          </div>
        ) : null}
      </Dialog>
      <ConfirmDialog
        open={pendingPermanentConfirm !== null}
        title={__('Permanently disable this policy?', 'ncdlabs-site-access-policies')}
        confirmLabel={__('Disable permanently', 'ncdlabs-site-access-policies')}
        busy={busyId !== null}
        onConfirm={() => void confirmPermanent()}
        onClose={() => {
          if (busyId === null) {
            setPendingPermanentConfirm(null);
          }
        }}
      >
        <p>
          {sprintf(
            /* translators: %s: policy name */
            __('“%s” will stay disabled until you enable it again. This is permanent.', 'ncdlabs-site-access-policies'),
            pendingPermanentConfirm?.name ?? ''
          )}
        </p>
      </ConfirmDialog>
    </>
  );
}
