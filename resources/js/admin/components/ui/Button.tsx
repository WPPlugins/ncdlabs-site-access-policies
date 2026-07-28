import type { ButtonHTMLAttributes, ReactNode } from 'react';

type Variant =
  | 'primary'
  | 'secondary'
  | 'tertiary'
  | 'ghost'
  | 'danger'
  | 'danger-secondary'
  | 'link';

type Size = 'compact' | 'standard' | 'large';

type Props = ButtonHTMLAttributes<HTMLButtonElement> & {
  variant?: Variant;
  size?: Size;
  loading?: boolean;
  iconOnly?: boolean;
  children?: ReactNode;
};

const variantClass: Record<Variant, string> = {
  primary: '',
  secondary: 'secondary',
  tertiary: 'wpapm-btn--tertiary',
  ghost: 'wpapm-btn--ghost',
  danger: 'danger',
  'danger-secondary': 'wpapm-btn--danger-secondary',
  link: 'wpapm-btn--link',
};

const sizeClass: Record<Size, string> = {
  compact: 'wpapm-btn--compact',
  standard: '',
  large: 'wpapm-btn--large',
};

export function Button({
  variant = 'primary',
  size = 'standard',
  loading = false,
  iconOnly = false,
  className = '',
  disabled,
  children,
  type = 'button',
  ...rest
}: Props) {
  const classes = [
    'wpapm-btn',
    variantClass[variant],
    sizeClass[size],
    iconOnly ? 'wpapm-btn--icon' : '',
    loading ? 'wpapm-btn--loading' : '',
    className,
  ]
    .filter(Boolean)
    .join(' ');

  return (
    <button
      type={type}
      className={classes}
      disabled={disabled || loading}
      aria-busy={loading || undefined}
      {...rest}
    >
      {children}
    </button>
  );
}
