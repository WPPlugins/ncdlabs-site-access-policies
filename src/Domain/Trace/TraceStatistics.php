<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Trace;

/**
 * Aggregate counts for an EvaluationTrace.
 */
final readonly class TraceStatistics
{
    public function __construct(
        public int $eventCount,
        public int $policyCount,
        public int $conditionCount,
        public int $authenticationCount,
        public int $authorizationCount,
        public int $challengeCount,
        public float $totalDurationMs,
        public int $warningCount,
    ) {
    }

    /**
     * @param list<TraceEvent> $flatEvents
     */
    public static function fromEvents(array $flatEvents): self
    {
        $policy = 0;
        $condition = 0;
        $authn = 0;
        $authz = 0;
        $challenge = 0;
        $warnings = 0;
        $duration = 0.0;
        foreach ($flatEvents as $event) {
            match ($event->type) {
                TraceEventType::PolicyLoaded,
                TraceEventType::PolicySkipped,
                TraceEventType::PolicyMatched,
                TraceEventType::PolicyNoMatch => $policy++,
                TraceEventType::ConditionEvaluated => $condition++,
                TraceEventType::AuthenticationEvaluated => $authn++,
                TraceEventType::AuthorizationEvaluated => $authz++,
                TraceEventType::ChallengeSelected,
                TraceEventType::ChallengeRequired => $challenge++,
                TraceEventType::ConfigurationWarning,
                TraceEventType::PerformanceWarning => $warnings++,
                default => null,
            };
            if ($event->durationMs !== null) {
                $duration += $event->durationMs;
            }
        }

        return new self(
            count($flatEvents),
            $policy,
            $condition,
            $authn,
            $authz,
            $challenge,
            round($duration, 3),
            $warnings,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'event_count' => $this->eventCount,
            'policy_count' => $this->policyCount,
            'condition_count' => $this->conditionCount,
            'authentication_count' => $this->authenticationCount,
            'authorization_count' => $this->authorizationCount,
            'challenge_count' => $this->challengeCount,
            'total_duration_ms' => $this->totalDurationMs,
            'warning_count' => $this->warningCount,
        ];
    }
}
