import { useEffect, useId, useRef, type ReactNode } from 'react';
import { __ } from '../../lib/i18n';

type Props = {
  open: boolean;
  title: string;
  children: ReactNode;
  footer?: ReactNode;
  size?: 'sm' | 'md' | 'lg';
  onClose: () => void;
};

export function Drawer({ open, title, children, footer, size = 'md', onClose }: Props) {
  const titleId = useId();
  const panelRef = useRef<HTMLDivElement>(null);
  const previousFocus = useRef<HTMLElement | null>(null);

  useEffect(() => {
    if (!open) {
      return;
    }
    previousFocus.current = document.activeElement as HTMLElement | null;
    panelRef.current?.focus();
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        onClose();
      }
    };
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('keydown', onKey);
      previousFocus.current?.focus?.();
    };
  }, [open, onClose]);

  if (!open) {
    return null;
  }

  return (
    <>
      <div className="wpapm-backdrop" onClick={onClose} aria-hidden="true" />
      <div
        ref={panelRef}
        className={`wpapm-drawer wpapm-drawer--${size}`}
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        tabIndex={-1}
      >
        <div className="wpapm-drawer__header">
          <h2 id={titleId} className="wpapm-drawer__title">
            {title}
          </h2>
          <button type="button" className="wpapm-icon-btn" aria-label={__('Close', 'ncdlabs-site-access-policies')} onClick={onClose}>
            ×
          </button>
        </div>
        <div className="wpapm-drawer__body">{children}</div>
        {footer ? <div className="wpapm-drawer__footer">{footer}</div> : null}
      </div>
    </>
  );
}
