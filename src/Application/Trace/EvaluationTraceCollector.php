<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Trace;

use WPAccessPolicyManager\Domain\Trace\EvaluationTrace;
use WPAccessPolicyManager\Domain\Trace\TraceEngine;
use WPAccessPolicyManager\Domain\Trace\TraceEventType;

/**
 * Optional collector. When disabled, implementations must be no-ops with negligible cost.
 */
interface EvaluationTraceCollector
{
    public function isEnabled(): bool;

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
    ): string;

    /** Begin a nested frame; subsequent records default to this parent until pop. */
    public function push(string $eventId): void;

    public function pop(): void;

    public function currentParentId(): ?string;

    /**
     * @param array<string, mixed> $meta
     */
    public function finish(?string $outcome = null, ?string $reasonCode = null, array $meta = []): EvaluationTrace;
}
