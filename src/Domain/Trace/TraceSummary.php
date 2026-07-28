<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Trace;

/**
 * Human-oriented summary derived from a completed EvaluationTrace.
 */
final readonly class TraceSummary
{
    /**
     * @param list<string> $highlights
     */
    public function __construct(
        public string $outcome,
        public string $reasonCode,
        public ?string $matchedPolicyName,
        public ?int $matchedPolicyId,
        public array $highlights,
        public TraceStatistics $statistics,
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
            'highlights' => $this->highlights,
            'statistics' => $this->statistics->toArray(),
        ];
    }
}
