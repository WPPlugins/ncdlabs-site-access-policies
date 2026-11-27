import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { Button } from '../ui/Button';
import { __ } from '../../lib/i18n';
import { useFocusTrap } from './useFocusTrap';

export type CoachmarkStep = 'nav-settings' | 'setup-rerun';

type Props = {
  step: CoachmarkStep;
  onDismiss: () => void;
};

const COPY: Record<CoachmarkStep, { title: string; body: string }> = {
  'nav-settings': {
    title: __('Find the setup wizard anytime', 'ncdlabs-site-access-policies'),
    body: __(
      "Open Settings in the plugin nav. From there you can start PePper's setup wizard when you're ready.",
      'ncdlabs-site-access-policies'
    ),
  },
  'setup-rerun': {
    title: __('Start the wizard here', 'ncdlabs-site-access-policies'),
    body: __(
      'Choose Re-run setup wizard on this page to open the assistant and build your first policy.',
      'ncdlabs-site-access-policies'
    ),
  },
};

function targetSelector(step: CoachmarkStep): string {
  return step === 'nav-settings'
    ? '[data-wpapm-tour="nav-settings"]'
    : '[data-wpapm-tour="setup-rerun"]';
}

type Rect = { top: number; left: number; width: number; height: number };

export function SetupCoachmark({ step, onDismiss }: Props) {
  const [rect, setRect] = useState<Rect | null>(null);
  const dialogRef = useRef<HTMLDivElement>(null);
  const copy = COPY[step];
  useFocusTrap(dialogRef, true, onDismiss);

  useLayoutEffect(() => {
    let cancelled = false;
    let attempts = 0;

    const measure = () => {
      if (cancelled) {
        return;
      }
      const el = document.querySelector(targetSelector(step)) as HTMLElement | null;
      if (!el) {
        setRect(null);
        if (attempts < 40) {
          attempts += 1;
          window.requestAnimationFrame(measure);
        }
        return;
      }
      const reducedMotion = typeof window.matchMedia === 'function'
        && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      el.scrollIntoView?.({ block: 'nearest', inline: 'nearest', behavior: reducedMotion ? 'auto' : 'smooth' });
      const r = el.getBoundingClientRect();
      const pad = 6;
      setRect({
        top: r.top - pad,
        left: r.left - pad,
        width: r.width + pad * 2,
        height: r.height + pad * 2,
      });
    };

    measure();
    window.addEventListener('resize', measure);
    window.addEventListener('scroll', measure, true);
    return () => {
      cancelled = true;
      window.removeEventListener('resize', measure);
      window.removeEventListener('scroll', measure, true);
    };
  }, [step]);

  useEffect(() => {
    const el = document.querySelector(targetSelector(step)) as HTMLElement | null;
    if (!el) {
      return;
    }
    el.classList.add('wpapm-coachmark-target');
    return () => el.classList.remove('wpapm-coachmark-target');
  }, [step]);

  const tipStyle =
    rect == null
      ? undefined
      : ({
          top: Math.min(rect.top + rect.height + 12, window.innerHeight - 160),
          left: Math.min(Math.max(16, rect.left), window.innerWidth - 320),
        } as const);

  return (
    <div ref={dialogRef} className="wpapm-coachmark" role="dialog" aria-modal="true" aria-label={copy.title} tabIndex={-1}>
      {rect ? (
        <div
          className="wpapm-coachmark__spotlight"
          style={{
            top: rect.top,
            left: rect.left,
            width: rect.width,
            height: rect.height,
          }}
          aria-hidden="true"
        />
      ) : (
        <div className="wpapm-coachmark__scrim" aria-hidden="true" />
      )}
      <div className="wpapm-coachmark__tip" style={tipStyle}>
        <p className="wpapm-coachmark__step">{__('Step 1 of 1', 'ncdlabs-site-access-policies')}</p>
        <h3 className="wpapm-coachmark__title">{copy.title}</h3>
        <p className="wpapm-coachmark__body">{copy.body}</p>
        <div className="wpapm-actions wpapm-actions--end">
          <Button size="compact" onClick={onDismiss}>
            {__('Got it', 'ncdlabs-site-access-policies')}
          </Button>
        </div>
      </div>
    </div>
  );
}
