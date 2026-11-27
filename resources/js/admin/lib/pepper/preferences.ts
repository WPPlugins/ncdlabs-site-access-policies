const DISMISS_KEY = 'wpapm-pepper-dismissed';
const ENABLED_KEY = 'wpapm-pepper-guidance';

export function isPepperGuidanceEnabled(): boolean {
  let local: string | null;
  try {
    local = window.localStorage.getItem(ENABLED_KEY);
  } catch {
    return window.wpapmAdmin?.pepper?.guidanceEnabled !== false;
  }
  if (local === '0') return false;
  if (local === '1') return true;
  return window.wpapmAdmin?.pepper?.guidanceEnabled !== false;
}

export function setPepperGuidanceEnabled(enabled: boolean): void {
  try {
    window.localStorage.setItem(ENABLED_KEY, enabled ? '1' : '0');
  } catch {
    // Preferences are optional; private browsing policies may disable storage.
  }
}

function dismissedSet(): Set<string> {
  try {
    const raw = window.localStorage.getItem(DISMISS_KEY);
    const arr = raw ? (JSON.parse(raw) as unknown) : [];
    return new Set(Array.isArray(arr) ? arr.map(String) : []);
  } catch {
    return new Set();
  }
}

export function isPepperMessageDismissed(messageKey: string): boolean {
  return dismissedSet().has(messageKey);
}

export function dismissPepperMessage(messageKey: string): void {
  const next = dismissedSet();
  next.add(messageKey);
  try {
    window.localStorage.setItem(DISMISS_KEY, JSON.stringify([...next]));
  } catch {
    // Dismissals remain temporary when browser storage is unavailable.
  }
}

export function clearPepperDismissals(): void {
  try {
    window.localStorage.removeItem(DISMISS_KEY);
  } catch {
    // Nothing to clear when browser storage is unavailable.
  }
}
