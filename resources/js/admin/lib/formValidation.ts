import { __, sprintf } from './i18n';

export const PASSWORD_MIN_LENGTH = 8;
export const SESSION_DURATION_MIN_SECONDS = 300;
export const IDLE_TIMEOUT_MIN_SECONDS = 60;
export const POLICY_SESSION_MIN_SECONDS = 60;
export const AUDIT_RETENTION_MIN_DAYS = 1;

export type FieldErrors = Record<string, string>;

export function hasFieldErrors(errors: FieldErrors): boolean {
  return Object.values(errors).some((message) => Boolean(message));
}

export function fieldClassName(error?: string, extra = ''): string {
  return ['wpapm-field', extra, error ? 'wpapm-field--error' : ''].filter(Boolean).join(' ');
}

export function passwordError(value: string, required = false): string {
  if (value === '') {
    return required ? __('Password is required.', 'ncdlabs-site-access-policies') : '';
  }
  if (value.length < PASSWORD_MIN_LENGTH) {
    return __('Password must be at least 8 characters.', 'ncdlabs-site-access-policies');
  }
  return '';
}

export function requiredText(value: string, message: string): string {
  return value.trim() === '' ? message : '';
}

export function minNumberError(value: number, min: number, message: string): string {
  if (!Number.isFinite(value) || value < min) {
    return message;
  }
  return '';
}

export function setupScopeError(scopeType: string, scopeValue: string): string {
  if (scopeType === 'entire_site') {
    return '';
  }
  const value = scopeValue.trim();
  if (value === '') {
    return __('Enter a scope value for path or domain name protection.', 'ncdlabs-site-access-policies');
  }
  if (value.includes('(?') || value.includes('++') || /\(\?[^)]*\)/.test(value)) {
    return __('Invalid wildcard syntax.', 'ncdlabs-site-access-policies');
  }
  if ((value.match(/\*/g) || []).length > 2) {
    return __('Overly broad wildcards are not allowed.', 'ncdlabs-site-access-policies');
  }
  if (scopeType === 'hostname' && value.includes('/')) {
    return __('Domain name scopes cannot include a path. Use domain name and path combination.', 'ncdlabs-site-access-policies');
  }
  if (scopeType === 'path' && !value.startsWith('/')) {
    return __('Path scopes must start with /.', 'ncdlabs-site-access-policies');
  }
  return '';
}

export function policyScopeError(scopeType: string, scopeValue: string): string {
  if (scopeType === 'entire_site') {
    return '';
  }
  const value = scopeValue.trim();
  if (value === '') {
    return __('Scope value is required.', 'ncdlabs-site-access-policies');
  }
  if (value.includes('(?') || value.includes('++') || /\(\?[^)]*\)/.test(value)) {
    return __('Invalid wildcard syntax.', 'ncdlabs-site-access-policies');
  }
  if (
    ['wildcard_hostname', 'wildcard_path', 'hostname_and_path'].includes(scopeType) &&
    (value.match(/\*/g) || []).length > 2
  ) {
    return __('Overly broad wildcards are not allowed.', 'ncdlabs-site-access-policies');
  }
  if (['exact_hostname', 'wildcard_hostname'].includes(scopeType) && value.includes('/')) {
    return __('Domain name scopes cannot include a path. Use domain name and path combination.', 'ncdlabs-site-access-policies');
  }
  if (['exact_path', 'wildcard_path'].includes(scopeType) && !value.startsWith('/')) {
    return __('Path scopes must start with /.', 'ncdlabs-site-access-policies');
  }
  return '';
}

export function emailDomainError(value: string): string {
  const domain = value.trim().replace(/^@+/, '').toLowerCase();
  if (domain === '') {
    return __('Enter an email domain.', 'ncdlabs-site-access-policies');
  }
  if (domain.includes('*')) {
    return __('Exact domains only; wildcards are not supported.', 'ncdlabs-site-access-policies');
  }
  if (
    domain.includes('/') ||
    domain.includes(' ') ||
    !domain.includes('.') ||
    domain.startsWith('.') ||
    domain.endsWith('.')
  ) {
    return __('Enter a valid domain such as example.com.', 'ncdlabs-site-access-policies');
  }
  return '';
}

export function loginUrlError(value: string): string {
  const raw = value.trim();
  if (raw === '') {
    return __('Enter the WordPress login page address.', 'ncdlabs-site-access-policies');
  }
  if (raw.startsWith('//') || /^(javascript|data|vbscript):/i.test(raw)) {
    return __('Login page address must be a path or same-site URL.', 'ncdlabs-site-access-policies');
  }
  return '';
}

export function optionalEmailError(value: string): string {
  const v = value.trim();
  if (v === '') {
    return '';
  }
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) {
    return __('Enter a valid email address.', 'ncdlabs-site-access-policies');
  }
  return '';
}

export function optionalHttpUrlError(value: string): string {
  const v = value.trim();
  if (v === '') {
    return '';
  }
  try {
    const url = new URL(v);
    if (url.protocol !== 'http:' && url.protocol !== 'https:') {
      return __('Enter an http or https URL.', 'ncdlabs-site-access-policies');
    }
  } catch {
    return __('Enter a valid URL.', 'ncdlabs-site-access-policies');
  }
  return '';
}

export function jsonObjectError(raw: string, label: string): string {
  const trimmed = raw.trim();
  if (trimmed === '') {
    return '';
  }
  try {
    const parsed = JSON.parse(trimmed) as unknown;
    if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
      return sprintf(
        /* translators: %s: field label */
        __('%s must be a JSON object.', 'ncdlabs-site-access-policies'),
        label
      );
    }
  } catch {
    return sprintf(
      /* translators: %s: field label */
      __('%s must be valid JSON.', 'ncdlabs-site-access-policies'),
      label
    );
  }
  return '';
}

export function focusFirstError(errors: FieldErrors, fieldIds: Record<string, string>): void {
  for (const [key, message] of Object.entries(errors)) {
    if (!message) {
      continue;
    }
    const id = fieldIds[key] ?? key;
    const el = document.getElementById(id);
    if (el instanceof HTMLElement) {
      el.focus();
      return;
    }
  }
}
