<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Trace;

use WPAccessPolicyManager\Domain\Trace\EvaluationTrace;
use WPAccessPolicyManager\Domain\Trace\TraceEngine;
use WPAccessPolicyManager\Domain\Trace\TraceEventType;

/**
 * Request-scoped optional tracing (like SimulationRuntimeContext).
 * Engines call through this facade; when inactive, calls are no-ops.
 */
final class EvaluationTraceContext
{
    private ?EvaluationTraceCollector $active = null;

    private ?EvaluationTrace $last = null;

    public function isEnabled(): bool
    {
        return $this->active !== null && $this->active->isEnabled();
    }

    public function activeId(): ?string
    {
        return $this->active instanceof BufferedEvaluationTraceCollector
            ? $this->active->id()
            : null;
    }

    public function begin(?string $id = null): EvaluationTraceCollector
    {
        $id = $id ?: ('trc_' . bin2hex(random_bytes(8)));
        $this->active = new BufferedEvaluationTraceCollector($id);
        $this->last = null;

        return $this->active;
    }

    public function collector(): EvaluationTraceCollector
    {
        return $this->active ?? NullEvaluationTraceCollector::instance();
    }

    /**
     * @param array<string, mixed> $diagnostics
     */
    public function record(
        TraceEventType $type,
        TraceEngine $engine,
        string $message = '',
        ?string $reasonCode = null,
        ?float $durationMs = null,
        array $diagnostics = [],
        ?string $parentId = null,
    ): string {
        if (! $this->isEnabled()) {
            return '';
        }

        return $this->collector()->record($type, $engine, $message, $reasonCode, $durationMs, $diagnostics, $parentId);
    }

    public function push(string $eventId): void
    {
        if ($this->isEnabled()) {
            $this->collector()->push($eventId);
        }
    }

    public function pop(): void
    {
        if ($this->isEnabled()) {
            $this->collector()->pop();
        }
    }

    /**
     * @param array<string, mixed> $meta
     */
    public function finish(?string $outcome = null, ?string $reasonCode = null, array $meta = []): ?EvaluationTrace
    {
        if ($this->active === null) {
            return null;
        }
        $trace = $this->active->finish($outcome, $reasonCode, $meta);
        $this->active = null;
        $this->last = $trace;

        return $trace;
    }

    public function last(): ?EvaluationTrace
    {
        return $this->last;
    }

    public function clear(): void
    {
        $this->active = null;
    }
}
