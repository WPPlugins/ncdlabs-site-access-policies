import { useMemo, useState, type ReactNode } from 'react';
import { PepperMascot } from '../pepper/PepperMascot';
import { Button } from '../ui/Button';
import {
  resolvePepperGuidance,
  type PepperContextInput,
  type PepperGuidanceResult,
} from '../../lib/pepper/contextEngine';
import {
  dismissPepperMessage,
  isPepperGuidanceEnabled,
  isPepperMessageDismissed,
} from '../../lib/pepper/preferences';
import { pepperMessage } from '../../lib/pepper/messages';
import { pepperMotionClass, usePrefersReducedMotion } from '../../lib/pepper/motion';

type Props = {
  context: PepperContextInput;
  onCta?: (guidance: PepperGuidanceResult) => void;
  size?: 'small' | 'medium' | 'large' | 'hero';
  className?: string;
  /** When true, render compact tip row without panel chrome. */
  compact?: boolean;
  children?: ReactNode;
};

/**
 * Contextual PePper guide — only mounts when the context engine returns guidance
 * and the user has not dismissed/disabled it.
 */
export function PepperGuide({ context, onCta, size = 'medium', className = '', compact }: Props) {
  const reduced = usePrefersReducedMotion();
  const [, setDismissEpoch] = useState(0);
  const enabled = isPepperGuidanceEnabled();

  const guidance = useMemo(() => {
    if (!enabled) return null;
    return resolvePepperGuidance({ ...context, guidanceEnabled: true });
  }, [context, enabled]);

  if (!guidance) return null;
  if (guidance.dismissible && isPepperMessageDismissed(guidance.messageKey)) return null;

  const motionClass = pepperMotionClass(guidance.motion, reduced);

  return (
    <aside
      className={`wpapm-pepper-guide ${compact ? 'wpapm-pepper-guide--compact' : 'wpapm-panel'} ${className}`.trim()}
      aria-label={guidance.title}
      data-pepper-message={guidance.messageKey}
      data-pepper-severity={guidance.severity}
    >
      <div className="wpapm-pepper-guide__layout">
        <div className={motionClass}>
          <PepperMascot
            pose={guidance.pose}
            size={size}
            alt={`PePper: ${guidance.title}`}
            caption={undefined}
            align="start"
          />
        </div>
        <div className="wpapm-pepper-guide__copy">
          <h2 className="wpapm-section-title">{guidance.title}</h2>
          <p className="wpapm-section-lead">{guidance.body}</p>
          <div className="wpapm-actions">
            {guidance.cta ? (
              <Button
                variant="secondary"
                size="compact"
                onClick={() => {
                  if (guidance.docsUrl && !onCta) {
                    window.open(guidance.docsUrl, '_blank', 'noopener,noreferrer');
                  } else {
                    onCta?.(guidance);
                  }
                }}
              >
                {guidance.cta}
              </Button>
            ) : null}
            {guidance.dismissible ? (
              <Button
                variant="ghost"
                size="compact"
                onClick={() => {
                  dismissPepperMessage(guidance.messageKey);
                  setDismissEpoch((n) => n + 1);
                }}
              >
                {pepperMessage('ui.dismiss').title}
              </Button>
            ) : null}
          </div>
        </div>
      </div>
    </aside>
  );
}
