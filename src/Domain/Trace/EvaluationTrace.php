<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Trace;

/**
 * Immutable completed evaluation trace — single product-wide model.
 *
 * @param list<TraceEvent> $events Flat chronological events (parent_id links form the tree).
 * @param list<TraceNode> $tree Nested presentation tree.
 */
final readonly class EvaluationTrace
{
    /**
     * @param list<TraceEvent> $events
     * @param list<TraceNode> $tree
     * @param array<string, mixed> $meta
     */
    public function __construct(
        public string $id,
        public float $startedAtMs,
        public float $completedAtMs,
        public array $events,
        public array $tree,
        public TraceStatistics $statistics,
        public ?string $outcome = null,
        public ?string $reasonCode = null,
        public array $meta = [],
    ) {
    }

    public function summary(): TraceSummary
    {
        $highlights = [];
        $matchedName = null;
        $matchedId = null;
        foreach ($this->events as $event) {
            if ($event->type === TraceEventType::PolicyMatched) {
                $matchedName = is_string($event->diagnostics['policy_name'] ?? null)
                    ? $event->diagnostics['policy_name']
                    : $event->message;
                $matchedId = isset($event->diagnostics['policy_id']) ? (int) $event->diagnostics['policy_id'] : null;
                $highlights[] = $event->message;
            }
            if (in_array($event->type, [
                TraceEventType::AuthenticationEvaluated,
                TraceEventType::AuthorizationEvaluated,
                TraceEventType::ChallengeSelected,
                TraceEventType::AccessGranted,
                TraceEventType::AccessDenied,
                TraceEventType::ChallengeRequired,
            ], true)) {
                $highlights[] = $event->message;
            }
        }

        return new TraceSummary(
            $this->outcome ?? 'unknown',
            $this->reasonCode ?? '',
            $matchedName,
            $matchedId,
            array_values(array_unique($highlights)),
            $this->statistics,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'started_at_ms' => $this->startedAtMs,
            'completed_at_ms' => $this->completedAtMs,
            'duration_ms' => round($this->completedAtMs - $this->startedAtMs, 3),
            'outcome' => $this->outcome,
            'reason_code' => $this->reasonCode,
            'events' => array_map(static fn (TraceEvent $e): array => $e->toArray(), $this->events),
            'tree' => array_map(static fn (TraceNode $n): array => $n->toArray(), $this->tree),
            'statistics' => $this->statistics->toArray(),
            'summary' => $this->summary()->toArray(),
            'meta' => $this->meta,
        ];
    }

    /**
     * Safe export envelope for Support Mode / Diagnostics.
     *
     * @return array<string, mixed>
     */
    public function export(): array
    {
        return [
            'format' => 'wpapm_evaluation_trace',
            'version' => 1,
            'exported_at' => gmdate('c'),
            'trace' => $this->toArray(),
        ];
    }
}
