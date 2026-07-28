export const AUDIT_COLUMNS_STORAGE_KEY = 'wpapm-audit-columns';

export type AuditColumnId =
  | 'created_at'
  | 'user'
  | 'event_type'
  | 'result'
  | 'severity'
  | 'reason'
  | 'id'
  | 'actor'
  | 'subject'
  | 'policy_id'
  | 'user_id'
  | 'credential_id'
  | 'ip_address'
  | 'user_agent'
  | 'metadata';

export type AuditColumnDef = {
  id: AuditColumnId;
  label: string;
};

export const AUDIT_COLUMN_CATALOG: AuditColumnDef[] = [
  { id: 'created_at', label: 'When' },
  { id: 'user', label: 'User' },
  { id: 'event_type', label: 'Event' },
  { id: 'result', label: 'Result' },
  { id: 'severity', label: 'Severity' },
  { id: 'reason', label: 'Reason' },
  { id: 'id', label: 'ID' },
  { id: 'actor', label: 'Actor' },
  { id: 'subject', label: 'Subject' },
  { id: 'policy_id', label: 'Policy ID' },
  { id: 'user_id', label: 'User ID' },
  { id: 'credential_id', label: 'Credential' },
  { id: 'ip_address', label: 'IP' },
  { id: 'user_agent', label: 'User agent' },
  { id: 'metadata', label: 'Metadata' },
];

export const AUDIT_COLUMN_DEFAULTS: AuditColumnId[] = [
  'created_at',
  'user',
  'event_type',
  'result',
  'severity',
  'reason',
];

const CATALOG_IDS = new Set<string>(AUDIT_COLUMN_CATALOG.map((column) => column.id));

const LABEL_BY_ID = Object.fromEntries(
  AUDIT_COLUMN_CATALOG.map((column) => [column.id, column.label])
) as Record<AuditColumnId, string>;

export function isAuditColumnId(value: unknown): value is AuditColumnId {
  return typeof value === 'string' && CATALOG_IDS.has(value);
}

/** Keep known unique ids in order; fall back to defaults when empty. */
export function normalizeAuditColumns(ids: unknown): AuditColumnId[] {
  if (!Array.isArray(ids)) {
    return [...AUDIT_COLUMN_DEFAULTS];
  }
  const seen = new Set<AuditColumnId>();
  const next: AuditColumnId[] = [];
  for (const item of ids) {
    if (!isAuditColumnId(item) || seen.has(item)) {
      continue;
    }
    seen.add(item);
    next.push(item);
  }
  return next.length > 0 ? next : [...AUDIT_COLUMN_DEFAULTS];
}

export function auditColumnsEqual(a: AuditColumnId[], b: AuditColumnId[]): boolean {
  if (a.length !== b.length) {
    return false;
  }
  return a.every((id, index) => id === b[index]);
}

export function isDefaultAuditColumns(ids: AuditColumnId[]): boolean {
  return auditColumnsEqual(ids, AUDIT_COLUMN_DEFAULTS);
}

export function loadAuditColumns(storage: Storage | null = defaultStorage()): AuditColumnId[] {
  if (!storage) {
    return [...AUDIT_COLUMN_DEFAULTS];
  }
  try {
    const raw = storage.getItem(AUDIT_COLUMNS_STORAGE_KEY);
    if (!raw) {
      return [...AUDIT_COLUMN_DEFAULTS];
    }
    return normalizeAuditColumns(JSON.parse(raw) as unknown);
  } catch {
    return [...AUDIT_COLUMN_DEFAULTS];
  }
}

export function saveAuditColumns(
  ids: AuditColumnId[],
  storage: Storage | null = defaultStorage()
): AuditColumnId[] {
  const normalized = normalizeAuditColumns(ids);
  if (!storage) {
    return normalized;
  }
  try {
    if (isDefaultAuditColumns(normalized)) {
      storage.removeItem(AUDIT_COLUMNS_STORAGE_KEY);
    } else {
      storage.setItem(AUDIT_COLUMNS_STORAGE_KEY, JSON.stringify(normalized));
    }
  } catch {
    // Ignore quota / private-mode failures; preference is best-effort.
  }
  return normalized;
}

/** Full catalog order with visibility toggles applied: visible first (in preference order), then hidden. */
export function catalogOrderWithVisibility(visible: AuditColumnId[]): AuditColumnId[] {
  const visibleSet = new Set(visible);
  const orderedVisible = normalizeAuditColumns(visible);
  const hidden = AUDIT_COLUMN_CATALOG.map((column) => column.id).filter(
    (id) => !visibleSet.has(id)
  );
  return [...orderedVisible, ...hidden];
}

export function toggleAuditColumn(visible: AuditColumnId[], id: AuditColumnId): AuditColumnId[] {
  if (visible.includes(id)) {
    return normalizeAuditColumns(visible.filter((item) => item !== id));
  }
  return normalizeAuditColumns([...visible, id]);
}

export function moveAuditColumn(
  order: AuditColumnId[],
  id: AuditColumnId,
  direction: 'up' | 'down'
): AuditColumnId[] {
  const next = [...order];
  const index = next.indexOf(id);
  if (index < 0) {
    return next;
  }
  const swapWith = direction === 'up' ? index - 1 : index + 1;
  if (swapWith < 0 || swapWith >= next.length) {
    return next;
  }
  [next[index], next[swapWith]] = [next[swapWith], next[index]];
  return next;
}

/**
 * Reorder only among currently visible columns (up/down in the table sense).
 * Hidden columns stay appended after visible ones in catalog order.
 */
export function moveVisibleAuditColumn(
  visible: AuditColumnId[],
  id: AuditColumnId,
  direction: 'up' | 'down'
): AuditColumnId[] {
  if (!visible.includes(id)) {
    return visible;
  }
  return moveAuditColumn(visible, id, direction);
}

export function auditColumnLabel(id: AuditColumnId): string {
  return LABEL_BY_ID[id];
}

export function formatAuditCell(row: Record<string, unknown>, id: AuditColumnId): string {
  switch (id) {
    case 'user': {
      if (row.user_login) {
        return String(row.user_login);
      }
      if (row.user_id) {
        return String(row.user_id);
      }
      return '—';
    }
    case 'metadata': {
      const value = row.metadata;
      if (value == null || value === '') {
        return '—';
      }
      if (typeof value === 'string') {
        return value || '—';
      }
      try {
        return JSON.stringify(value);
      } catch {
        return String(value);
      }
    }
    default: {
      const value = row[id];
      if (value == null || value === '') {
        return '—';
      }
      return String(value);
    }
  }
}

/** Values used for client-side audit search. */
export function auditSearchHaystack(row: Record<string, unknown>): string {
  return AUDIT_COLUMN_CATALOG.map((column) => formatAuditCell(row, column.id))
    .join(' ')
    .toLowerCase();
}

function defaultStorage(): Storage | null {
  try {
    return typeof localStorage === 'undefined' ? null : localStorage;
  } catch {
    return null;
  }
}
