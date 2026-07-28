import type { ReactNode } from 'react';
import { PepperMascot } from '../pepper/PepperMascot';
import type { PepperPose, PepperSize } from '../pepper/poses';
import { Button } from '../ui/Button';

type Props = {
  title: string;
  children?: ReactNode;
  pose?: PepperPose;
  size?: PepperSize | number;
  primaryAction?: { label: string; onClick: () => void };
  secondaryAction?: { label: string; onClick: () => void };
  compact?: boolean;
  table?: boolean;
};

export function EmptyState({
  title,
  children,
  pose,
  size,
  primaryAction,
  secondaryAction,
  compact,
  table,
}: Props) {
  const classes = [
    table ? '' : 'wpapm-panel',
    'wpapm-empty',
    compact ? 'wpapm-empty--compact' : '',
    table ? 'wpapm-empty--table' : '',
  ]
    .filter(Boolean)
    .join(' ');

  const mascotSize = size ?? (compact ? 'small' : 'medium');

  return (
    <div className={classes}>
      {pose ? (
        <div className="wpapm-empty__media">
          <PepperMascot pose={pose} size={mascotSize} decorative />
        </div>
      ) : null}
      <h2 className="wpapm-empty__title">{title}</h2>
      {children ? <div className="wpapm-empty__body">{children}</div> : null}
      {(primaryAction || secondaryAction) && (
        <div className="wpapm-actions wpapm-actions--center">
          {secondaryAction ? (
            <Button variant="secondary" onClick={secondaryAction.onClick}>
              {secondaryAction.label}
            </Button>
          ) : null}
          {primaryAction ? (
            <Button onClick={primaryAction.onClick}>{primaryAction.label}</Button>
          ) : null}
        </div>
      )}
    </div>
  );
}
