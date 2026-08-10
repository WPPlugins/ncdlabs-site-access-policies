import { __ } from '../../lib/i18n';
import type { ReactNode } from 'react';
import { useId, useState } from 'react';

type Props = {
  children: ReactNode;
  label?: string;
};

/** Instant help tooltip (no intentional delay). Opens on hover and keyboard focus. */
export function HelpTooltip({ children, label = __('Help', 'ncdlabs-site-access-policies') }: Props) {
  const id = useId();
  const [open, setOpen] = useState(false);

  return (
    <span style={{ position: 'relative', display: 'inline-flex' }}>
      <button
        type="button"
        className="wpapm-help-trigger"
        aria-label={label}
        aria-describedby={open ? id : undefined}
        onMouseEnter={() => setOpen(true)}
        onMouseLeave={() => setOpen(false)}
        onFocus={() => setOpen(true)}
        onBlur={() => setOpen(false)}
      >
        ?
      </button>
      {open ? (
        <span id={id} role="tooltip" className="wpapm-tooltip" style={{ left: 22, top: -4 }}>
          {children}
        </span>
      ) : null}
    </span>
  );
}
