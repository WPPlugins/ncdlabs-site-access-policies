<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Infrastructure\Policy;

use WPAccessPolicyManager\Application\Policy\PolicySnapshotRepository;
use WPAccessPolicyManager\Domain\Policy\PolicySnapshot;
use WPAccessPolicyManager\Policy\PolicyListSource;

/**
 * Adapts existing PolicyRepository (array hydration) to PolicySnapshotRepository.
 * Schedule + status filtering for active policy snapshots (eval cache key: wpapm_active_policies).
 */
final class ArrayPolicySnapshotRepository implements PolicySnapshotRepository
{
    /** @var list<PolicySnapshot>|null */
    private ?array $memoized = null;

    public function __construct(
        private readonly PolicyListSource $policies,
        private readonly PolicySnapshotMapper $mapper,
        private readonly ?\DateTimeImmutable $now = null,
    ) {
    }

    public function findEnabledInEvaluationOrder(): array
    {
        if ($this->memoized !== null) {
            return $this->memoized;
        }

        $now = $this->now ?? new \DateTimeImmutable('now');
        $rows = $this->loadActiveRows($now);
        $snapshots = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $snapshots[] = $this->mapper->fromPersistedArray($row);
        }

        $this->memoized = $snapshots;

        return $this->memoized;
    }

    public function findDefaultPolicy(): ?PolicySnapshot
    {
        foreach ($this->findEnabledInEvaluationOrder() as $snapshot) {
            if ($snapshot->isDefault) {
                return $snapshot;
            }
        }

        foreach ($this->policies->all(false) as $row) {
            if (! is_array($row) || empty($row['is_default'])) {
                continue;
            }

            return $this->mapper->fromPersistedArray($row);
        }

        return null;
    }

    public function clearMemoization(): void
    {
        $this->memoized = null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadActiveRows(\DateTimeImmutable $now): array
    {
        // Minute-keyed cache avoids sticking with stale include/exclude across schedule boundaries.
        $cacheKey = 'wpapm_active_policies_' . gmdate('YmdHi', $now->getTimestamp());
        if (function_exists('wp_cache_get')) {
            $cached = wp_cache_get($cacheKey, 'wpapm');
            if (is_array($cached)) {
                /** @var list<array<string, mixed>> $cached */
                return $cached;
            }
        }

        $timestamp = $now->getTimestamp();
        $filtered = array_values(array_filter(
            $this->policies->all(true),
            static function (array $policy) use ($timestamp): bool {
                $status = (string) ($policy['status'] ?? '');
                $statusOk = in_array($status, ['enabled', 'observe-only', 'scheduled'], true)
                    || ! empty($policy['is_default']);
                if (! $statusOk) {
                    return false;
                }
                if (! empty($policy['starts_at'])) {
                    $start = strtotime((string) $policy['starts_at'] . ' UTC');
                    if ($start === false) {
                        $start = strtotime((string) $policy['starts_at']);
                    }
                    if ($start !== false && $start > $timestamp) {
                        return false;
                    }
                }
                if (! empty($policy['ends_at'])) {
                    $end = strtotime((string) $policy['ends_at'] . ' UTC');
                    if ($end === false) {
                        $end = strtotime((string) $policy['ends_at']);
                    }
                    if ($end !== false && $end < $timestamp) {
                        return false;
                    }
                }

                return true;
            },
        ));

        if (function_exists('wp_cache_set')) {
            wp_cache_set($cacheKey, $filtered, 'wpapm', 60);
        }

        return $filtered;
    }
}
