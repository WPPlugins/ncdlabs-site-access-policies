import { __ } from '../../lib/i18n';

type Props = {
  variant?: 'text' | 'title' | 'card' | 'row';
  width?: string | number;
  className?: string;
};

export function Skeleton({ variant = 'text', width, className = '' }: Props) {
  return (
    <span
      className={`wpapm-skeleton wpapm-skeleton--${variant} ${className}`.trim()}
      style={{ width }}
      aria-hidden="true"
    />
  );
}

export function TableSkeleton({ rows = 5 }: { rows?: number }) {
  return (
    <div aria-busy="true" aria-label={__('Loading', 'ncdlabs-site-access-policies')}>
      {Array.from({ length: rows }).map((_, i) => (
        <Skeleton key={i} variant="row" />
      ))}
    </div>
  );
}
