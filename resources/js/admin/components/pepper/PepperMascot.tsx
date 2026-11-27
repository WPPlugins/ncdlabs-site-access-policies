import type { ReactNode } from 'react';
import { __, sprintf } from '../../lib/i18n';
import {
  PEPPER_POSE_FILES,
  PEPPER_SIZE_PX,
  pepperAssetUrl,
  type PepperPose,
  type PepperSize,
} from './poses';

type Props = {
  pose: PepperPose;
  size?: PepperSize | number;
  alt?: string;
  decorative?: boolean;
  caption?: ReactNode;
  align?: 'start' | 'center' | 'end';
  className?: string;
  lazy?: boolean;
};

export function PepperMascot({
  pose,
  size = 'medium',
  alt,
  decorative = false,
  caption,
  align = 'center',
  className = '',
  lazy = true,
}: Props) {
  const file = PEPPER_POSE_FILES[pose];
  const px = typeof size === 'number' ? size : PEPPER_SIZE_PX[size];
  const src = pepperAssetUrl(file);
  const alignClass =
    align === 'start' ? 'flex-start' : align === 'end' ? 'flex-end' : 'center';

  return (
    <figure
      className={`wpapm-pepper ${className}`.trim()}
      style={{
        display: 'flex',
        flexDirection: 'column',
        alignItems: alignClass,
        margin: 0,
        gap: 8,
      }}
    >
      <img
        src={src}
        width={px}
        height={px}
        alt={decorative ? '' : alt ?? sprintf(__('PePper pose: %s', 'ncdlabs-site-access-policies'), pose)}
        aria-hidden={decorative ? true : undefined}
        loading={lazy ? 'lazy' : 'eager'}
        decoding="async"
        style={{
          width: px,
          height: 'auto',
          maxWidth: '100%',
          objectFit: 'contain',
          display: 'block',
        }}
      />
      {caption ? <figcaption className="wpapm-field-hint">{caption}</figcaption> : null}
    </figure>
  );
}
