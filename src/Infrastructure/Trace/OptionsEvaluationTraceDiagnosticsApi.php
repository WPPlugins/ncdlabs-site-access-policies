<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Infrastructure\Trace;

use WPAccessPolicyManager\Application\Trace\EvaluationTraceDiagnosticsApi;
use WPAccessPolicyManager\Application\Trace\ExplainDecisionService;
use WPAccessPolicyManager\Domain\Trace\EvaluationTrace;
use WPAccessPolicyManager\Domain\Trace\TraceSummary;

/**
 * Remembers recent traces (options-backed) and controls temporary live tracing.
 */
final class OptionsEvaluationTraceDiagnosticsApi implements EvaluationTraceDiagnosticsApi
{
    private const TRACES_OPTION = 'wpapm_evaluation_traces';

    private const LIVE_OPTION = 'wpapm_live_trace_enabled';

    private const LIVE_UNTIL_OPTION = 'wpapm_live_trace_until';

    /** Live tracing auto-expires after one hour (Support Mode). */
    private const LIVE_TTL_SECONDS = 3600;

    private const MAX = 25;

    public function __construct(
        private readonly ExplainDecisionService $explain = new ExplainDecisionService(),
    ) {
    }

    public function retrieve(string $id): ?EvaluationTrace
    {
        foreach ($this->stored() as $row) {
            if (($row['id'] ?? '') === $id && is_array($row['payload'] ?? null)) {
                return $this->hydrate($row['payload']);
            }
        }

        return null;
    }

    public function export(string $id): ?array
    {
        $trace = $this->retrieve($id);

        return $trace?->export();
    }

    public function summarize(EvaluationTrace $trace): TraceSummary
    {
        return $trace->summary();
    }

    public function explain(EvaluationTrace $trace): string
    {
        return $this->explain->explain($trace);
    }

    public function remember(EvaluationTrace $trace): void
    {
        if ($trace->id === '') {
            return;
        }
        $rows = $this->stored();
        $rows = array_values(array_filter(
            $rows,
            static fn (array $r): bool => ($r['id'] ?? '') !== $trace->id,
        ));
        array_unshift($rows, [
            'id' => $trace->id,
            'outcome' => $trace->outcome,
            'reason_code' => $trace->reasonCode,
            'completed_at_ms' => $trace->completedAtMs,
            'payload' => $trace->toArray(),
        ]);
        if (count($rows) > self::MAX) {
            $rows = array_slice($rows, 0, self::MAX);
        }
        update_option(self::TRACES_OPTION, $rows, false);
    }

    public function recent(int $limit = 20): array
    {
        $out = [];
        foreach (array_slice($this->stored(), 0, max(1, $limit)) as $row) {
            $out[] = [
                'id' => (string) ($row['id'] ?? ''),
                'outcome' => isset($row['outcome']) ? (string) $row['outcome'] : null,
                'reason_code' => isset($row['reason_code']) ? (string) $row['reason_code'] : null,
                'completed_at_ms' => (float) ($row['completed_at_ms'] ?? 0),
            ];
        }

        return $out;
    }

    public function isLiveTracingEnabled(): bool
    {
        if (! (bool) get_option(self::LIVE_OPTION, false)) {
            return false;
        }
        $until = (int) get_option(self::LIVE_UNTIL_OPTION, 0);
        if ($until > 0 && time() > $until) {
            $this->enableLiveTracing(false);

            return false;
        }

        return true;
    }

    public function enableLiveTracing(bool $enabled): void
    {
        update_option(self::LIVE_OPTION, $enabled, false);
        if ($enabled) {
            update_option(self::LIVE_UNTIL_OPTION, time() + self::LIVE_TTL_SECONDS, false);
        } else {
            delete_option(self::LIVE_UNTIL_OPTION);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function stored(): array
    {
        $raw = get_option(self::TRACES_OPTION, []);
        if (! is_array($raw)) {
            return [];
        }

        $days = max(1, (int) get_option('wpapm_audit_retention_days', 30));
        $cutoffMs = (time() - ($days * DAY_IN_SECONDS)) * 1000;
        $rows = array_values(array_filter($raw, static function ($row) use ($cutoffMs): bool {
            return is_array($row)
                && isset($row['completed_at_ms'])
                && (float) $row['completed_at_ms'] >= $cutoffMs;
        }));
        if (count($rows) !== count($raw)) {
            update_option(self::TRACES_OPTION, $rows, false);
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function hydrate(array $payload): EvaluationTrace
    {
        // Prefer reconstructing via buffered collector finish shape.
        $events = [];
        foreach ((array) ($payload['events'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $events[] = new \WPAccessPolicyManager\Domain\Trace\TraceEvent(
                (string) ($row['id'] ?? ''),
                \WPAccessPolicyManager\Domain\Trace\TraceEngine::tryFrom((string) ($row['engine'] ?? ''))
                    ?? \WPAccessPolicyManager\Domain\Trace\TraceEngine::Decision,
                \WPAccessPolicyManager\Domain\Trace\TraceEventType::tryFrom((string) ($row['type'] ?? ''))
                    ?? \WPAccessPolicyManager\Domain\Trace\TraceEventType::EvaluationCompleted,
                (string) ($row['message'] ?? ''),
                (float) ($row['timestamp_ms'] ?? 0),
                isset($row['parent_id']) ? (string) $row['parent_id'] : null,
                isset($row['reason_code']) ? (string) $row['reason_code'] : null,
                isset($row['duration_ms']) ? (float) $row['duration_ms'] : null,
                is_array($row['diagnostics'] ?? null) ? $row['diagnostics'] : [],
            );
        }

        $stats = \WPAccessPolicyManager\Domain\Trace\TraceStatistics::fromEvents($events);

        return new EvaluationTrace(
            (string) ($payload['id'] ?? ''),
            (float) ($payload['started_at_ms'] ?? 0),
            (float) ($payload['completed_at_ms'] ?? 0),
            $events,
            [],
            $stats,
            isset($payload['outcome']) ? (string) $payload['outcome'] : null,
            isset($payload['reason_code']) ? (string) $payload['reason_code'] : null,
            is_array($payload['meta'] ?? null) ? $payload['meta'] : [],
        );
    }
}
