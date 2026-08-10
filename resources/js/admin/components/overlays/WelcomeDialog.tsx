import { useEffect, useId, useRef } from 'react';
import { PepperMascot } from '../pepper/PepperMascot';
import { Button } from '../ui/Button';
import { __ } from '../../lib/i18n';

type Props = {
  open: boolean;
  onStartNow: () => void;
  onMaybeLater: () => void;
};

export function WelcomeDialog({ open, onStartNow, onMaybeLater }: Props) {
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
        onMaybeLater();
      }
    };
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('keydown', onKey);
      previousFocus.current?.focus?.();
    };
  }, [open, onMaybeLater]);

  if (!open) {
    return null;
  }

  return (
    <>
      <div className="wpapm-backdrop" aria-hidden="true" />
      <div
        ref={panelRef}
        className="wpapm-dialog wpapm-dialog--md wpapm-welcome-dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        tabIndex={-1}
      >
        <div className="wpapm-welcome-dialog__hero">
          <PepperMascot
            pose="wizard"
            size="hero"
            alt={__('PePper the setup wizard', 'ncdlabs-site-access-policies')}
            lazy={false}
          />
        </div>
        <div className="wpapm-dialog__body wpapm-welcome-dialog__body">
          <h2 id={titleId} className="wpapm-dialog__title wpapm-welcome-dialog__title">
            {__('ncdLabs Site Access Policies', 'ncdlabs-site-access-policies')}
          </h2>
          <p className="wpapm-welcome-dialog__lead">
            {__(
              "I'm PePper, your setup wizard. Protect this site with your first access policy — about a minute to get started.",
              'ncdlabs-site-access-policies'
            )}
          </p>
        </div>
        <div className="wpapm-dialog__footer">
          <div className="wpapm-actions wpapm-actions--dialog">
            <Button variant="secondary" onClick={onMaybeLater}>
              {__('Maybe later', 'ncdlabs-site-access-policies')}
            </Button>
            <Button onClick={onStartNow}>{__('Start setup now', 'ncdlabs-site-access-policies')}</Button>
          </div>
        </div>
      </div>
    </>
  );
}
