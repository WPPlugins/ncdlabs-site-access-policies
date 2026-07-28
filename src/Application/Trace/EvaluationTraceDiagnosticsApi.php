<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Trace;

use WPAccessPolicyManager\Domain\Trace\EvaluationTrace;
use WPAccessPolicyManager\Domain\Trace\TraceStatistics;
use WPAccessPolicyManager\Domain\Trace\TraceSummary;

/**
 * Internal diagnostics API for retrieve / export / summarize / explain.
 * Future REST endpoints and Support Mode reuse this surface.
 */
interface EvaluationTraceDiagnosticsApi
{
    public function retrieve(string $id): ?EvaluationTrace;

    /**
     * @return array<string, mixed>
     */
    public function export(string $id): ?array;

    public function summarize(EvaluationTrace $trace): TraceSummary;

    public function explain(EvaluationTrace $trace): string;

    public function remember(EvaluationTrace $trace): void;

    /**
     * @return list<array{id: string, outcome: ?string, reason_code: ?string, completed_at_ms: float}>
     */
    public function recent(int $limit = 20): array;

    public function isLiveTracingEnabled(): bool;

    public function enableLiveTracing(bool $enabled): void;
}
