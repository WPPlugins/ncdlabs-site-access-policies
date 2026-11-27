<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Simulation;

use WPAccessPolicyManager\Domain\Trace\EvaluationTrace;

/**
 * Full simulation report from production DecisionEngine output.
 *
 * @param list<SimulationTimelineStep> $timeline
 * @param list<array<string, mixed>> $policiesEvaluated
 * @param array<string, mixed> $diagnostics
 * @param array<string, mixed> $performance
 */
final readonly class SimulationReport
{
    /**
     * @param list<SimulationTimelineStep> $timeline
     * @param list<array<string, mixed>> $policiesEvaluated
     * @param array<string, mixed> $diagnostics
     * @param array<string, mixed> $performance
     * @param list<string> $authenticationMethods
     */
    public function __construct(
        public string $outcome,
        public string $reasonCode,
        public ?int $matchedPolicyId,
        public string $matchedPolicyName,
        public bool $observeMode,
        public string $challengeType,
        public string $challengeStrategy,
        public bool $authenticationRequired,
        public bool $authenticationSatisfied,
        public bool $authorizationAllowed,
        public array $timeline,
        public array $policiesEvaluated,
        public array $diagnostics,
        public array $performance,
        public SimulationRequest $request,
        public ?EvaluationTrace $trace = null,
        public string $explanation = '',
        public ?string $traceId = null,
        public array $authenticationMethods = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'outcome' => $this->outcome,
            'reason_code' => $this->reasonCode,
            'matched_policy' => $this->matchedPolicyId !== null ? [
                'id' => $this->matchedPolicyId,
                'name' => $this->matchedPolicyName,
            ] : null,
            'observe_mode' => $this->observeMode,
            'challenge' => [
                'type' => $this->challengeType,
                'strategy' => $this->challengeStrategy,
            ],
            'authentication' => [
                'required' => $this->authenticationRequired,
                'satisfied' => $this->authenticationSatisfied,
                'methods' => $this->authenticationMethods,
            ],
            'authorization' => [
                'allowed' => $this->authorizationAllowed,
            ],
            'timeline' => array_map(
                static fn (SimulationTimelineStep $s): array => $s->toArray(),
                $this->timeline,
            ),
            'policies_evaluated' => $this->policiesEvaluated,
            'diagnostics' => $this->diagnostics,
            'performance' => $this->performance,
            'request' => $this->request->toArray(),
            'trace_id' => $this->traceId ?? $this->trace?->id,
            'explanation' => $this->explanation,
            'trace' => $this->trace?->toArray(),
        ];
    }
}
