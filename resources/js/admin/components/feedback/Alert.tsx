import type { ReactNode } from 'react';
import { __ } from '../../lib/i18n';

type Variant = 'info' | 'success' | 'warning' | 'danger' | 'neutral';

type Props = {
  variant?: Variant;
  title?: string;
  children: ReactNode;
  actions?: ReactNode;
  compact?: boolean;
  page?: boolean;
  onDismiss?: () => void;
  role?: 'alert' | 'status';
  className?: string;
};

export function Alert({
  variant = 'info',
  title,
  children,
  actions,
  compact,
  page,
  onDismiss,
  role = 'status',
  className = '',
}: Props) {
  const classes = [
    'wpapm-alert',
    `wpapm-alert--${variant}`,
    compact ? 'wpapm-alert--compact' : '',
    page ? 'wpapm-alert--page' : '',
    className,
  ]
    .filter(Boolean)
    .join(' ');

  return (
    <div className={classes} role={role}>
      <div className="wpapm-alert__body">
        {title ? <p className="wpapm-alert__title">{title}</p> : null}
        <div className="wpapm-alert__message">{children}</div>
        {actions ? <div className="wpapm-alert__actions">{actions}</div> : null}
      </div>
      {onDismiss ? (
        <button
          type="button"
          className="wpapm-icon-btn"
          aria-label={__('Dismiss', 'ncdlabs-site-access-policies')}
          onClick={onDismiss}
        >
          ×
        </button>
      ) : null}
    </div>
  );
}
