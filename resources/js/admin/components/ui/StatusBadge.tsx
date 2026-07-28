import type { ReactNode } from 'react';

export type BadgeTone = 'success' | 'danger' | 'warning' | 'info' | 'neutral';

type BadgeProps = {
  tone?: BadgeTone;
  className?: string;
  title?: string;
  children: ReactNode;
};

type StatusBadgeProps = {
  status: string;
  className?: string;
};

function badgeToneClass(tone: BadgeTone): string {
  return `wpapm-badge--${tone}`;
}

function toneFromStatus(status: string): BadgeTone {
  const normalized = status.trim().toLowerCase().replace(/\s+/g, '_');
  if (normalized === 'enabled' || normalized === 'active' || normalized === 'ok') {
    return 'success';
  }
  if (
    normalized === 'revoked' ||
    normalized === 'disabled' ||
    normalized === 'denied' ||
    normalized === 'expired' ||
    normalized === 'fail' ||
    normalized === 'critical'
  ) {
    return 'danger';
  }
  if (
    normalized === 'draft' ||
    normalized === 'pending' ||
    normalized === 'observe' ||
    normalized === 'observe_only' ||
    normalized === 'warning' ||
    normalized === 'warn'
  ) {
    return 'warning';
  }
  if (normalized === 'info') {
    return 'info';
  }
  return 'neutral';
}

function formatStatusLabel(status: string): string {
  const trimmed = status.trim();
  if (!trimmed) {
    return '—';
  }
  const spaced = trimmed.replace(/_/g, ' ');
  return spaced.charAt(0).toUpperCase() + spaced.slice(1);
}

export function Badge({ tone = 'neutral', className = '', title, children }: BadgeProps) {
  const classes = ['wpapm-badge', badgeToneClass(tone), className].filter(Boolean).join(' ');
  return (
    <span className={classes} title={title}>
      {children}
    </span>
  );
}

export function StatusBadge({ status, className = '' }: StatusBadgeProps) {
  return (
    <Badge tone={toneFromStatus(status)} className={className}>
      {formatStatusLabel(status)}
    </Badge>
  );
}

/** Map simulator / diagnostic outcome strings to badge tones. */
export function toneFromOutcome(outcome: string): BadgeTone {
  if (outcome === 'allow' || outcome === 'observe_only_allow') return 'success';
  if (outcome === 'deny' || outcome === 'configuration_error') return 'danger';
  if (outcome === 'challenge_required') return 'warning';
  return 'info';
}
