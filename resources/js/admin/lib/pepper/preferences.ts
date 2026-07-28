const DISMISS_KEY = 'wpapm-pepper-dismissed';
const ENABLED_KEY = 'wpapm-pepper-guidance';

export function isPepperGuidanceEnabled(): boolean {
  const local = localStorage.getItem(ENABLED_KEY);
  if (local === '0') return false;
  if (local === '1') return true;
  return window.wpapmAdmin?.pepper?.guidanceEnabled !== false;
}

export function setPepperGuidanceEnabled(enabled: boolean): void {
  localStorage.setItem(ENABLED_KEY, enabled ? '1' : '0');
}

function dismissedSet(): Set<string> {
  try {
    const raw = localStorage.getItem(DISMISS_KEY);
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
  localStorage.setItem(DISMISS_KEY, JSON.stringify([...next]));
}

export function clearPepperDismissals(): void {
  localStorage.removeItem(DISMISS_KEY);
}
