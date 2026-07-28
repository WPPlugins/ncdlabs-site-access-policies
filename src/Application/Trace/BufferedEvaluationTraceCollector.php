<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Trace;

use WPAccessPolicyManager\Domain\Trace\EvaluationTrace;
use WPAccessPolicyManager\Domain\Trace\TraceEngine;
use WPAccessPolicyManager\Domain\Trace\TraceEvent;
use WPAccessPolicyManager\Domain\Trace\TraceEventType;
use WPAccessPolicyManager\Domain\Trace\TraceNode;
use WPAccessPolicyManager\Domain\Trace\TraceRedactor;
use WPAccessPolicyManager\Domain\Trace\TraceStatistics;

/**
 * In-memory collector for one evaluation. Builds a nested tree on finish().
 */
final class BufferedEvaluationTraceCollector implements EvaluationTraceCollector
{
    private float $startedAtMs;

    /** @var list<array{id:string,engine:TraceEngine,type:TraceEventType,message:string,timestamp_ms:float,parent_id:?string,reason_code:?string,duration_ms:?float,diagnostics:array<string,mixed>}> */
    private array $raw = [];

    /** @var list<string> */
    private array $stack = [];

    private int $seq = 0;

    public function __construct(
        private readonly string $id,
        ?float $startedAtMs = null,
    ) {
        $this->startedAtMs = $startedAtMs ?? (hrtime(true) / 1e6);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function isEnabled(): bool
    {
        return true;
    }

    public function record(
        TraceEventType $type,
        TraceEngine $engine,
        string $message = '',
        ?string $reasonCode = null,
        ?float $durationMs = null,
        array $diagnostics = [],
        ?string $parentId = null,
    ): string {
        ++$this->seq;
        $id = $this->id . ':' . $this->seq;
        $parent = $parentId ?? $this->currentParentId();
        $this->raw[] = [
            'id' => $id,
            'engine' => $engine,
            'type' => $type,
            'message' => $message,
            'timestamp_ms' => hrtime(true) / 1e6,
            'parent_id' => $parent,
            'reason_code' => $reasonCode,
            'duration_ms' => $durationMs,
            'diagnostics' => TraceRedactor::redact($diagnostics),
        ];

        return $id;
    }

    public function push(string $eventId): void
    {
        if ($eventId !== '') {
            $this->stack[] = $eventId;
        }
    }

    public function pop(): void
    {
        array_pop($this->stack);
    }

    public function currentParentId(): ?string
    {
        if ($this->stack === []) {
            return null;
        }

        return $this->stack[array_key_last($this->stack)];
    }

    public function finish(?string $outcome = null, ?string $reasonCode = null, array $meta = []): EvaluationTrace
    {
        $completed = hrtime(true) / 1e6;
        $flat = [];
        foreach ($this->raw as $row) {
            $flat[] = new TraceEvent(
                $row['id'],
                $row['engine'],
                $row['type'],
                $row['message'],
                $row['timestamp_ms'],
                $row['parent_id'],
                $row['reason_code'],
                $row['duration_ms'],
                $row['diagnostics'],
            );
        }

        return new EvaluationTrace(
            $this->id,
            $this->startedAtMs,
            $completed,
            $flat,
            $this->buildTree($flat),
            TraceStatistics::fromEvents($flat),
            $outcome,
            $reasonCode,
            $meta,
        );
    }

    /**
     * @param list<TraceEvent> $flat
     * @return list<TraceNode>
     */
    private function buildTree(array $flat): array
    {
        /** @var array<string, list<TraceEvent>> $byParent */
        $byParent = [];
        foreach ($flat as $event) {
            $key = $event->parentId ?? '';
            $byParent[$key][] = $event;
        }

        $build = function (string $parentKey) use (&$build, $byParent): array {
            $nodes = [];
            foreach ($byParent[$parentKey] ?? [] as $event) {
                $nodes[] = new TraceNode($event, $build($event->id));
            }

            return $nodes;
        };

        return $build('');
    }
}
