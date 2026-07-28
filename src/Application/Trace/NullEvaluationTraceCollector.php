<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Trace;

use WPAccessPolicyManager\Domain\Trace\EvaluationTrace;
use WPAccessPolicyManager\Domain\Trace\TraceEngine;
use WPAccessPolicyManager\Domain\Trace\TraceEventType;
use WPAccessPolicyManager\Domain\Trace\TraceStatistics;

/**
 * Zero-allocation collector used when tracing is disabled.
 */
final class NullEvaluationTraceCollector implements EvaluationTraceCollector
{
    private static ?self $instance = null;

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    public function isEnabled(): bool
    {
        return false;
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
        return '';
    }

    public function push(string $eventId): void
    {
    }

    public function pop(): void
    {
    }

    public function currentParentId(): ?string
    {
        return null;
    }

    public function finish(?string $outcome = null, ?string $reasonCode = null, array $meta = []): EvaluationTrace
    {
        $now = 0.0;

        return new EvaluationTrace(
            '',
            $now,
            $now,
            [],
            [],
            new TraceStatistics(0, 0, 0, 0, 0, 0, 0.0, 0),
            $outcome,
            $reasonCode,
            $meta,
        );
    }
}
