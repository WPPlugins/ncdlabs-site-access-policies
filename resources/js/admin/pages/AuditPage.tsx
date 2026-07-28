import { useEffect, useMemo, useRef, useState } from 'react';
import { api } from '../lib/api';
import {
  AUDIT_COLUMN_DEFAULTS,
  auditColumnLabel,
  auditSearchHaystack,
  catalogOrderWithVisibility,
  formatAuditCell,
  isDefaultAuditColumns,
  loadAuditColumns,
  moveVisibleAuditColumn,
  saveAuditColumns,
  toggleAuditColumn,
  type AuditColumnId,
} from '../lib/auditColumns';
import { PageHeader } from '../components/layout/PageHeader';
import { Button } from '../components/ui/Button';
import { Icons } from '../components/ui/icons';
import { NoticeAlert, type Notice } from './shared/notice';

export function AuditPage() {
  const [rows, setRows] = useState<Array<Record<string, unknown>>>([]);
  const [query, setQuery] = useState('');
  const [selectedEvents, setSelectedEvents] = useState<string[]>([]);
  const [filtersOpen, setFiltersOpen] = useState(false);
  const [columnsOpen, setColumnsOpen] = useState(false);
  const [visibleColumns, setVisibleColumns] = useState<AuditColumnId[]>(() => loadAuditColumns());
  const [notice, setNotice] = useState<Notice | null>(null);
  const filterRef = useRef<HTMLDivElement>(null);
  const columnsRef = useRef<HTMLDivElement>(null);

  const columnsCustomized = !isDefaultAuditColumns(visibleColumns);
  const pickerOrder = useMemo(
    () => catalogOrderWithVisibility(visibleColumns),
    [visibleColumns]
  );

  const persistColumns = (next: AuditColumnId[]) => {
    setVisibleColumns(saveAuditColumns(next));
  };

  const load = async () => {
    try {
      setRows(await api<Array<Record<string, unknown>>>('/audit'));
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    }
  };

  useEffect(() => {
    void load();
  }, []);

  useEffect(() => {
    if (!filtersOpen && !columnsOpen) {
      return;
    }
    const onPointerDown = (event: MouseEvent) => {
      const target = event.target as Node;
      if (filtersOpen && filterRef.current && !filterRef.current.contains(target)) {
        setFiltersOpen(false);
      }
      if (columnsOpen && columnsRef.current && !columnsRef.current.contains(target)) {
        setColumnsOpen(false);
      }
    };
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setFiltersOpen(false);
        setColumnsOpen(false);
      }
    };
    document.addEventListener('mousedown', onPointerDown);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('mousedown', onPointerDown);
      document.removeEventListener('keydown', onKey);
    };
  }, [filtersOpen, columnsOpen]);

  const eventTypes = useMemo(() => {
    const set = new Set<string>();
    for (const row of rows) {
      const type = String(row.event_type ?? '').trim();
      if (type) {
        set.add(type);
      }
    }
    return [...set].sort((a, b) => a.localeCompare(b));
  }, [rows]);

  const filtered = useMemo(() => {
    const selected = new Set(selectedEvents);
    const q = query.trim().toLowerCase();
    return rows.filter((row) => {
      const eventType = String(row.event_type ?? '');
      if (selected.size > 0 && !selected.has(eventType)) {
        return false;
      }
      if (!q) {
        return true;
      }
      return auditSearchHaystack(row).includes(q);
    });
  }, [rows, query, selectedEvents]);

  const toggleEventType = (eventType: string) => {
    setSelectedEvents((current) =>
      current.includes(eventType) ? current.filter((item) => item !== eventType) : [...current, eventType]
    );
  };

  const onToggleColumn = (id: AuditColumnId) => {
    if (visibleColumns.includes(id) && visibleColumns.length === 1) {
      return;
    }
    persistColumns(toggleAuditColumn(visibleColumns, id));
  };

  const onMoveColumn = (id: AuditColumnId, direction: 'up' | 'down') => {
    persistColumns(moveVisibleAuditColumn(visibleColumns, id, direction));
  };

  const exportAudit = async (format: 'json' | 'csv') => {
    try {
      const result = await api<{ body: string }>(`/audit/export?format=${format}`);
      const blob = new Blob([result.body], { type: format === 'json' ? 'application/json' : 'text/csv' });
      const href = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = href;
      link.download = `wpapm-audit.${format}`;
      link.click();
      URL.revokeObjectURL(href);
    } catch (e) {
      setNotice({ message: (e as Error).message, variant: 'danger' });
    }
  };

  return (
    <>
      <PageHeader
        title="Audit Log"
        description="Search and export security-relevant events for this site."
        secondaryActions={
          <>
            <Button variant="secondary" onClick={() => void exportAudit('json')}>
              Export JSON
            </Button>
            <Button variant="secondary" onClick={() => void exportAudit('csv')}>
              Export CSV
            </Button>
          </>
        }
      />
      <NoticeAlert notice={notice} onDismiss={() => setNotice(null)} />
      <div className="wpapm-panel">
        <div className="wpapm-data-toolbar">
          <div className="wpapm-data-toolbar__filters">
            <div className="wpapm-search">
              <Icons.search className="wpapm-search__icon" />
              <input
                type="search"
                className="wpapm-input"
                value={query}
                onChange={(e) => setQuery(e.target.value)}
                placeholder="Search events, users, results…"
                aria-label="Search audit events"
              />
            </div>
            <div className="wpapm-filter-menu" ref={filterRef}>
              <button
                type="button"
                className={[
                  'wpapm-icon-btn',
                  'wpapm-filter-menu__trigger',
                  selectedEvents.length > 0 ? 'wpapm-filter-menu__trigger--active' : '',
                ]
                  .filter(Boolean)
                  .join(' ')}
                aria-label="Filter by event type"
                aria-expanded={filtersOpen}
                aria-haspopup="true"
                onClick={() => {
                  setFiltersOpen((open) => !open);
                  setColumnsOpen(false);
                }}
              >
                <Icons.filter />
              </button>
              {filtersOpen ? (
                <div className="wpapm-filter-menu__panel" role="group" aria-label="Event type filters">
                  <p className="wpapm-filter-menu__title">Event types</p>
                  {eventTypes.length === 0 ? (
                    <p className="wpapm-filter-menu__empty">No event types yet.</p>
                  ) : (
                    <div className="wpapm-checkbox-stack">
                      {eventTypes.map((eventType) => (
                        <label key={eventType} className="wpapm-checkbox">
                          <input
                            type="checkbox"
                            checked={selectedEvents.includes(eventType)}
                            onChange={() => toggleEventType(eventType)}
                          />
                          <span>{eventType}</span>
                        </label>
                      ))}
                    </div>
                  )}
                  {selectedEvents.length > 0 ? (
                    <div className="wpapm-actions wpapm-actions--end" style={{ marginTop: 12 }}>
                      <Button variant="secondary" size="compact" onClick={() => setSelectedEvents([])}>
                        Clear
                      </Button>
                    </div>
                  ) : null}
                </div>
              ) : null}
            </div>
            <div className="wpapm-filter-menu" ref={columnsRef}>
              <button
                type="button"
                className={[
                  'wpapm-icon-btn',
                  'wpapm-filter-menu__trigger',
                  columnsCustomized ? 'wpapm-filter-menu__trigger--active' : '',
                ]
                  .filter(Boolean)
                  .join(' ')}
                aria-label="Select columns"
                aria-expanded={columnsOpen}
                aria-haspopup="true"
                onClick={() => {
                  setColumnsOpen((open) => !open);
                  setFiltersOpen(false);
                }}
              >
                <Icons.columns />
              </button>
              {columnsOpen ? (
                <div
                  className="wpapm-filter-menu__panel wpapm-filter-menu__panel--columns"
                  role="group"
                  aria-label="Column visibility"
                >
                  <p className="wpapm-filter-menu__title">Columns</p>
                  <ul className="wpapm-column-menu__list">
                    {pickerOrder.map((id) => {
                      const checked = visibleColumns.includes(id);
                      const visibleIndex = visibleColumns.indexOf(id);
                      const canMoveUp = checked && visibleIndex > 0;
                      const canMoveDown = checked && visibleIndex >= 0 && visibleIndex < visibleColumns.length - 1;
                      const label = auditColumnLabel(id);
                      return (
                        <li key={id} className="wpapm-column-menu__row">
                          <label className="wpapm-checkbox">
                            <input
                              type="checkbox"
                              checked={checked}
                              disabled={checked && visibleColumns.length === 1}
                              onChange={() => onToggleColumn(id)}
                            />
                            <span>{label}</span>
                          </label>
                          <div className="wpapm-column-menu__reorder">
                            <button
                              type="button"
                              className="wpapm-icon-btn"
                              aria-label={`Move ${label} up`}
                              disabled={!canMoveUp}
                              onClick={() => onMoveColumn(id, 'up')}
                            >
                              <Icons.chevronUp />
                            </button>
                            <button
                              type="button"
                              className="wpapm-icon-btn"
                              aria-label={`Move ${label} down`}
                              disabled={!canMoveDown}
                              onClick={() => onMoveColumn(id, 'down')}
                            >
                              <Icons.chevronDown />
                            </button>
                          </div>
                        </li>
                      );
                    })}
                  </ul>
                  {columnsCustomized ? (
                    <div className="wpapm-actions wpapm-actions--end" style={{ marginTop: 12 }}>
                      <Button
                        variant="secondary"
                        size="compact"
                        onClick={() => persistColumns([...AUDIT_COLUMN_DEFAULTS])}
                      >
                        Reset defaults
                      </Button>
                    </div>
                  ) : null}
                </div>
              ) : null}
            </div>
          </div>
        </div>
        <table className="wpapm-table wpapm-table--responsive">
          <thead>
            <tr>
              {visibleColumns.map((id) => (
                <th key={id}>{auditColumnLabel(id)}</th>
              ))}
            </tr>
          </thead>
          <tbody>
            {filtered.length === 0 ? (
              <tr>
                <td colSpan={visibleColumns.length}>No audit events found.</td>
              </tr>
            ) : (
              filtered.map((row, index) => (
                <tr key={String(row.id ?? index)}>
                  {visibleColumns.map((id) => (
                    <td key={id} data-label={auditColumnLabel(id)}>
                      {formatAuditCell(row, id)}
                    </td>
                  ))}
                </tr>
              ))
            )}
          </tbody>
        </table>
      </div>
    </>
  );
}

