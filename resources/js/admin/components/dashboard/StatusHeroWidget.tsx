import { PepperMascot } from '../Pepper';
import type { PepperPose } from '../pepper/poses';
import { Button } from '../ui/Button';
import { Badge } from '../ui/StatusBadge';
import { pepperMessage, type PepperMessageKey } from '../../lib/pepper/messages';
import type { DashboardAction, DashboardData, StatusTone } from './types';
import { __, sprintf } from '../../lib/i18n';

const TONE_TO_BADGE: Record<StatusTone, 'success' | 'warning' | 'danger' | 'info'> = {
  ok: 'success',
  warn: 'warning',
  fail: 'danger',
  info: 'info',
};

function asPose(pose: string): PepperPose {
  return pose as PepperPose;
}

function asMessageKey(key: string): PepperMessageKey {
  return key as PepperMessageKey;
}

type Props = {
  data: DashboardData;
  onAction: (href: string) => void;
};

export function StatusHeroWidget({ data, onAction }: Props) {
  const tone = data.protection_status.tone;
  const pepperMsg = pepperMessage(asMessageKey(data.hero_pepper.message_key));
  const action: DashboardAction = data.primary_action;

  return (
    <section
      className={`wpapm-dash-hero wpapm-dash-hero--${tone}`}
      aria-label={__('Security status', 'ncdlabs-site-access-policies')}
      data-widget-id="status_hero"
    >
      <div className="wpapm-dash-hero__copy">
        <p className="wpapm-dash-hero__status">{data.protection_status.label}</p>
        <div className="wpapm-dash-hero__meta">
          <Badge tone={TONE_TO_BADGE[tone] ?? 'info'}>{__('Posture:', 'ncdlabs-site-access-policies')} {data.posture.label}</Badge>
          <Badge tone="neutral" title={__('Based on free checklist checks only', 'ncdlabs-site-access-policies')}>
            {sprintf(__('Score %d', 'ncdlabs-site-access-policies'), data.posture.score)}
          </Badge>
          <Badge>{data.license.edition}</Badge>
        </div>
        <p className="wpapm-dash-hero__pepper-msg">{pepperMsg.body}</p>
        {data.primary_recommendation ? (
          <p className="wpapm-dash-hero__primary">{data.primary_recommendation}</p>
        ) : null}
        <Button onClick={() => onAction(action.href)}>{action.label}</Button>
      </div>
      <div className="wpapm-dash-hero__media">
        <PepperMascot pose={asPose(data.hero_pepper.pose)} size="large" decorative />
      </div>
    </section>
  );
}
