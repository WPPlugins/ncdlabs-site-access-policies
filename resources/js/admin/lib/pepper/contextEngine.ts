import type { PepperPose } from '../../components/pepper/poses';
import { pepperMessage, type PepperMessageKey } from './messages';

export type PepperMotion = 'none' | 'fade' | 'slide' | 'bounce' | 'wave' | 'blink';

export type PepperContextInput = {
  page: string;
  action?: string;
  onboarding?: boolean;
  hasCustomPolicies?: boolean;
  maturity?: string;
  edition?: string;
  premiumRequired?: boolean;
  /** @deprecated Prefer premiumRequired */
  featureLocked?: boolean;
  validationError?: boolean;
  saveSuccess?: boolean;
  outcome?: string | null;
  diagnosticsTone?: string;
  liveTracing?: boolean;
  busy?: boolean;
  guidanceEnabled?: boolean;
};

export type PepperGuidanceResult = {
  messageKey: PepperMessageKey;
  pose: PepperPose;
  title: string;
  body: string;
  cta: string;
  severity: string;
  dismissible: boolean;
  priority: number;
  docsUrl: string;
  motion: PepperMotion;
};

type Candidate = Omit<PepperGuidanceResult, 'title' | 'body' | 'cta' | 'severity' | 'dismissible'> & {
  messageKey: PepperMessageKey;
};

function hydrate(c: Candidate): PepperGuidanceResult {
  const msg = pepperMessage(c.messageKey);
  return {
    ...c,
    title: msg.title,
    body: msg.body,
    cta: msg.cta ?? '',
    severity: msg.severity,
    dismissible: msg.dismissible,
  };
}

function fromOutcome(page: string, outcome: string): Candidate {
  const sim = page === 'simulator';
  if (outcome === 'allow' || outcome === 'observe_only_allow') {
    return {
      messageKey: sim ? 'simulator.allowed' : 'trace.outcome.allow',
      pose: 'success',
      priority: 88,
      docsUrl: '',
      motion: 'bounce',
    };
  }
  if (outcome === 'deny' || outcome === 'configuration_error') {
    return {
      messageKey: sim ? 'simulator.denied' : 'trace.outcome.deny',
      pose: 'concerned',
      priority: 88,
      docsUrl: '',
      motion: 'fade',
    };
  }
  if (outcome === 'challenge_required') {
    return {
      messageKey: sim ? 'simulator.challenge' : 'trace.outcome.challenge',
      pose: 'pointing',
      priority: 88,
      docsUrl: '',
      motion: 'slide',
    };
  }
  return {
    messageKey: 'diagnostics.explain',
    pose: 'checklist',
    priority: 40,
    docsUrl: '',
    motion: 'fade',
  };
}

/**
 * Deterministic PePper context engine (mirrors PHP PepperContextService).
 * Highest priority wins. Returns null when guidance should stay hidden.
 */
export function resolvePepperGuidance(input: PepperContextInput): PepperGuidanceResult | null {
  if (input.guidanceEnabled === false) return null;

  const candidates: Candidate[] = [];
  const page = input.page;

  if (input.premiumRequired || input.featureLocked) {
    candidates.push({
      messageKey: 'upgrade.feature',
      pose: 'protected',
      priority: 90,
      docsUrl: window.wpapmAdmin?.upgradeUrl ?? '',
      motion: 'fade',
    });
  }
  if (input.validationError) {
    candidates.push({
      messageKey: 'policy.validation_error',
      pose: 'pointing',
      priority: 85,
      docsUrl: '',
      motion: 'slide',
    });
  }
  if (input.saveSuccess) {
    candidates.push({
      messageKey: 'save.success',
      pose: 'success',
      priority: 70,
      docsUrl: '',
      motion: 'bounce',
    });
  }
  if (input.outcome) {
    candidates.push(fromOutcome(page, input.outcome));
  }
  if (input.busy && page === 'simulator') {
    candidates.push({
      messageKey: 'simulator.running',
      pose: 'thinking',
      priority: 80,
      docsUrl: '',
      motion: 'fade',
    });
  }
  if (input.liveTracing && page === 'diagnostics') {
    candidates.push({
      messageKey: 'diagnostics.live_on',
      pose: 'thinking',
      priority: 60,
      docsUrl: '',
      motion: 'fade',
    });
  }
  if (page === 'diagnostics' && input.diagnosticsTone) {
    candidates.push(
      input.diagnosticsTone === 'warn' || input.diagnosticsTone === 'fail'
        ? {
            messageKey: 'diagnostics.issues',
            pose: 'concerned',
            priority: 55,
            docsUrl: '',
            motion: 'fade',
          }
        : {
            messageKey: 'diagnostics.healthy',
            pose: 'success',
            priority: 40,
            docsUrl: '',
            motion: 'fade',
          }
    );
  }
  if (page === 'diagnostics' && input.action === 'explain') {
    candidates.push({
      messageKey: 'diagnostics.explain',
      pose: 'explain',
      priority: 75,
      docsUrl: '',
      motion: 'fade',
    });
  }
  if (page === 'simulator' && !input.outcome && !input.busy) {
    candidates.push({
      messageKey: 'simulator.idle',
      pose: 'welcome',
      priority: 30,
      docsUrl: '',
      motion: 'fade',
    });
  }
  if (page === 'setup') {
    if (input.action === 'complete') {
      candidates.push({
        messageKey: 'setup.success',
        pose: 'celebrating',
        priority: 95,
        docsUrl: '',
        motion: 'bounce',
      });
    } else {
      candidates.push({
        messageKey: 'setup.welcome',
        pose: 'wizard',
        priority: 50,
        docsUrl: '',
        motion: 'fade',
      });
    }
  }
  if (page === 'policies' && input.action === 'wizard_complete') {
    candidates.push({
      messageKey: 'policy.wizard_complete',
      pose: 'explain',
      priority: 50,
      docsUrl: '',
      motion: 'fade',
    });
  }
  if (page === 'dashboard') {
    if (input.onboarding || input.maturity === 'new_install' || input.maturity === 'setup_in_progress') {
      candidates.push({
        messageKey:
          input.maturity === 'setup_in_progress' ? 'dashboard.hero.setup' : 'dashboard.onboarding',
        pose: input.maturity === 'setup_in_progress' ? 'checklist' : 'wizard',
        priority: 100,
        docsUrl: '',
        motion: 'wave',
      });
    } else if (input.maturity === 'critical') {
      candidates.push({
        messageKey: 'dashboard.hero.critical',
        pose: 'concerned',
        priority: 98,
        docsUrl: '',
        motion: 'fade',
      });
    } else if (input.maturity === 'needs_attention') {
      candidates.push({
        messageKey: 'dashboard.hero.attention',
        pose: 'pointing',
        priority: 90,
        docsUrl: '',
        motion: 'slide',
      });
    } else if (input.maturity === 'observe_mode') {
      candidates.push({
        messageKey: 'dashboard.hero.observe',
        pose: 'inspect',
        priority: 50,
        docsUrl: '',
        motion: 'fade',
      });
    } else if (input.maturity === 'healthy') {
      candidates.push({
        messageKey: 'dashboard.hero.healthy',
        pose: 'protected',
        priority: 35,
        docsUrl: '',
        motion: 'fade',
      });
    } else if (input.hasCustomPolicies === false) {
      candidates.push({
        messageKey: 'dashboard.empty_policies',
        pose: 'checklist',
        priority: 45,
        docsUrl: '',
        motion: 'fade',
      });
    }
  }

  if (!candidates.length) return null;
  candidates.sort((a, b) => b.priority - a.priority);
  return hydrate(candidates[0]);
}
