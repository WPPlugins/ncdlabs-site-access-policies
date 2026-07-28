import { useId, useState, type ReactNode } from 'react';
import { Button } from './Button';

type Variant = 'primary' | 'secondary' | 'danger' | 'danger-secondary' | 'ghost' | 'tertiary';

type Props = {
  label: string;
  onClick: () => void;
  variant?: Variant;
  disabled?: boolean;
  loading?: boolean;
  children: ReactNode;
};

/** Icon-only button with hover/focus tooltip. */
export function IconActionButton({
  label,
  onClick,
  variant = 'secondary',
  disabled = false,
  loading = false,
  children,
}: Props) {
  const id = useId();
  const [open, setOpen] = useState(false);

  return (
    <span className="wpapm-icon-tooltip">
      <Button
        variant={variant}
        size="compact"
        iconOnly
        aria-label={label}
        aria-describedby={open ? id : undefined}
        disabled={disabled}
        loading={loading}
        onClick={onClick}
        onMouseEnter={() => setOpen(true)}
        onMouseLeave={() => setOpen(false)}
        onFocus={() => setOpen(true)}
        onBlur={() => setOpen(false)}
      >
        {children}
      </Button>
      {open && !disabled ? (
        <span id={id} role="tooltip" className="wpapm-tooltip wpapm-tooltip--action">
          {label}
        </span>
      ) : null}
    </span>
  );
}
