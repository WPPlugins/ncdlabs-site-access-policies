<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Trace;

use WPAccessPolicyManager\Domain\Simulation\SimulationTimelineStep;
use WPAccessPolicyManager\Domain\Trace\EvaluationTrace;
use WPAccessPolicyManager\Domain\Trace\TraceEventType;

/**
 * Renders EvaluationTrace into Simulation timeline steps (Presentation adapter).
 * Single source of truth — no parallel evaluation logic.
 *
 * @return list<SimulationTimelineStep>
 */
final class TraceTimelineAdapter
{
    /**
     * @return list<SimulationTimelineStep>
     */
    public function toTimeline(EvaluationTrace $trace): array
    {
        $steps = [];
        foreach ($trace->events as $event) {
            $kind = match ($event->engine) {
                default => $event->engine->value,
            };
            $status = match ($event->type) {
                TraceEventType::PolicyMatched,
                TraceEventType::AccessGranted => 'matched',
                TraceEventType::PolicyNoMatch,
                TraceEventType::PolicySkipped => 'no_match',
                TraceEventType::AccessDenied => 'denied',
                TraceEventType::ChallengeRequired,
                TraceEventType::ChallengeSelected => 'required',
                TraceEventType::AuthenticationEvaluated => str_contains(strtolower($event->message), 'required')
                    && ! str_contains(strtolower($event->message), 'satisfied')
                    ? 'required'
                    : 'satisfied',
                TraceEventType::AuthorizationEvaluated => str_contains(strtolower($event->message), 'denied')
                    ? 'denied'
                    : 'allowed',
                TraceEventType::ConfigurationWarning,
                TraceEventType::PerformanceWarning => 'warning',
                default => 'info',
            };
            $steps[] = new SimulationTimelineStep(
                $event->id,
                $event->message !== '' ? $event->message : $event->type->value,
                $kind,
                $status,
                $event->diagnostics,
            );
        }

        return $steps;
    }
}
