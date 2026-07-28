<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Pepper;

/**
 * Deterministic PePper context → guidance. Prefer higher priority when multiple apply.
 * Never surfaces secrets; only safe diagnostics flags.
 */
final class PepperContextService
{
    public function __construct(
        private readonly PepperMessageCatalog $messages = new PepperMessageCatalog(),
    ) {
    }

    public function resolve(PepperContext $context): ?PepperGuidance
    {
        if (! $context->guidanceEnabled) {
            return null;
        }

        $candidates = [];

        if ($context->premiumRequired) {
            $candidates[] = $this->build('upgrade.feature', PepperPoseId::Protected, 90, 'fade');
        }

        if ($context->validationError) {
            $candidates[] = $this->build('policy.validation_error', PepperPoseId::Pointing, 85, 'slide');
        }

        if ($context->saveSuccess) {
            $candidates[] = $this->build('save.success', PepperPoseId::Success, 70, 'bounce');
        }

        if ($context->outcome !== null) {
            $candidates[] = $this->fromOutcome($context->page, $context->outcome);
        }

        if ($context->busy && $context->page === 'simulator') {
            $candidates[] = $this->build('simulator.running', PepperPoseId::Thinking, 80, 'fade');
        }

        if ($context->liveTracing && $context->page === 'diagnostics') {
            $candidates[] = $this->build('diagnostics.live_on', PepperPoseId::Thinking, 60, 'fade');
        }

        if ($context->page === 'diagnostics' && $context->diagnosticsTone !== '') {
            $candidates[] = in_array($context->diagnosticsTone, ['warn', 'fail'], true)
                ? $this->build('diagnostics.issues', PepperPoseId::Concerned, 55, 'fade')
                : $this->build('diagnostics.healthy', PepperPoseId::Success, 40, 'fade');
        }

        if ($context->page === 'diagnostics' && $context->action === 'explain') {
            $candidates[] = $this->build('diagnostics.explain', PepperPoseId::Explain, 75, 'fade');
        }

        if ($context->page === 'simulator' && $context->outcome === null && ! $context->busy) {
            $candidates[] = $this->build('simulator.idle', PepperPoseId::Welcome, 30, 'fade');
        }

        if ($context->page === 'setup') {
            if ($context->action === 'complete') {
                $candidates[] = $this->build('setup.success', PepperPoseId::Celebrating, 95, 'bounce');
            } else {
                $candidates[] = $this->build('setup.welcome', PepperPoseId::Wizard, 50, 'fade');
            }
        }

        if ($context->page === 'policies' && $context->action === 'wizard_complete') {
            $candidates[] = $this->build('policy.wizard_complete', PepperPoseId::Explain, 50, 'fade');
        }

        if ($context->page === 'dashboard') {
            if ($context->onboarding) {
                $candidates[] = $this->build('dashboard.onboarding', PepperPoseId::Wizard, 100, 'wave');
            } elseif (! $context->hasCustomPolicies) {
                $candidates[] = $this->build('dashboard.empty_policies', PepperPoseId::Checklist, 45, 'fade');
            }
        }

        if ($candidates === []) {
            return null;
        }

        usort(
            $candidates,
            static fn (PepperGuidance $a, PepperGuidance $b): int => $b->priority <=> $a->priority
        );

        return $candidates[0];
    }

    private function fromOutcome(string $page, string $outcome): PepperGuidance
    {
        $sim = $page === 'simulator';

        return match ($outcome) {
            'allow', 'observe_only_allow' => $this->build(
                $sim ? 'simulator.allowed' : 'trace.outcome.allow',
                PepperPoseId::Success,
                88,
                'bounce',
            ),
            'deny', 'configuration_error' => $this->build(
                $sim ? 'simulator.denied' : 'trace.outcome.deny',
                PepperPoseId::Concerned,
                88,
                'fade',
            ),
            'challenge_required' => $this->build(
                $sim ? 'simulator.challenge' : 'trace.outcome.challenge',
                PepperPoseId::Pointing,
                88,
                'slide',
            ),
            default => $this->build('diagnostics.explain', PepperPoseId::Checklist, 40, 'fade'),
        };
    }

    private function build(string $key, PepperPoseId $pose, int $priority, string $motion): PepperGuidance
    {
        $def = $this->messages->get($key) ?? [
            'title' => $key,
            'body' => '',
            'severity' => 'info',
            'dismissible' => true,
        ];

        return new PepperGuidance(
            $key,
            $pose,
            $def['title'],
            $def['body'],
            $def['severity'],
            $def['dismissible'],
            $priority,
            $def['cta'] ?? '',
            '',
            $motion,
        );
    }
}
