import { useCallback, useEffect, useState } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
import { api } from '../../lib/api';
import { SetupCoachmark, type CoachmarkStep } from './SetupCoachmark';
import { WelcomeDialog } from './WelcomeDialog';

type DashboardFlags = {
  onboarding: boolean;
  welcome_seen: boolean;
};

type Props = {
  setNavExpanded: (expanded: boolean) => void;
  setMobileOpen: (open: boolean) => void;
};

export function WelcomeFlow({ setNavExpanded, setMobileOpen }: Props) {
  const navigate = useNavigate();
  const location = useLocation();
  const [welcomeOpen, setWelcomeOpen] = useState(false);
  const [tourStep, setTourStep] = useState<CoachmarkStep | null>(null);

  useEffect(() => {
    let cancelled = false;
    api<DashboardFlags>('/dashboard')
      .then((data) => {
        if (cancelled) {
          return;
        }
        const onSetup = location.pathname.startsWith('/setup');
        if (data.onboarding && !data.welcome_seen && !onSetup) {
          setWelcomeOpen(true);
        }
      })
      .catch(() => {
        // Leave welcome closed if dashboard flags cannot load.
      });
    return () => {
      cancelled = true;
    };
    // First paint only — do not re-open when the user navigates during the tour.
    // eslint-disable-next-line react-hooks/exhaustive-deps -- intentional mount check
  }, []);

  const coachStep: CoachmarkStep | null =
    tourStep === 'nav-settings' && location.pathname.startsWith('/settings')
      ? 'setup-rerun'
      : tourStep;

  const markWelcomeSeen = useCallback(async () => {
    try {
      await api('/settings', {
        method: 'POST',
        body: JSON.stringify({ welcome_seen: true }),
      });
    } catch {
      // Keep local UX even if persist fails; empty-state CTAs still cover setup.
    }
  }, []);

  const onStartNow = useCallback(() => {
    setWelcomeOpen(false);
    void markWelcomeSeen();
    navigate('/setup');
  }, [markWelcomeSeen, navigate]);

  const onMaybeLater = useCallback(() => {
    setWelcomeOpen(false);
    void markWelcomeSeen();
    setNavExpanded(true);
    setMobileOpen(true);
    setTourStep('nav-settings');
  }, [markWelcomeSeen, setMobileOpen, setNavExpanded]);

  const onDismissTour = useCallback(() => {
    setTourStep(null);
    setMobileOpen(false);
  }, [setMobileOpen]);

  return (
    <>
      <WelcomeDialog open={welcomeOpen} onStartNow={onStartNow} onMaybeLater={onMaybeLater} />
      {coachStep ? <SetupCoachmark step={coachStep} onDismiss={onDismissTour} /> : null}
    </>
  );
}
