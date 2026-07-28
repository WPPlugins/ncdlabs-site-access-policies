<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Simulation;

/**
 * Diff between a previous report and a fresh run.
 *
 * @param list<array{field: string, before: mixed, after: mixed}> $changes
 */
final readonly class SimulationDiff
{
    /**
     * @param list<array{field: string, before: mixed, after: mixed}> $changes
     */
    public function __construct(
        public bool $changed,
        public array $changes,
    ) {
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    public static function compare(array $before, array $after): self
    {
        $fields = [
            'outcome' => ['outcome'],
            'reason_code' => ['reason_code'],
            'matched_policy_id' => ['matched_policy', 'id'],
            'matched_policy_name' => ['matched_policy', 'name'],
            'challenge_type' => ['challenge', 'type'],
            'challenge_strategy' => ['challenge', 'strategy'],
            'authentication_satisfied' => ['authentication', 'satisfied'],
            'authorization_allowed' => ['authorization', 'allowed'],
        ];

        $changes = [];
        foreach ($fields as $label => $path) {
            $b = self::pathGet($before, $path);
            $a = self::pathGet($after, $path);
            if ($b !== $a) {
                $changes[] = ['field' => $label, 'before' => $b, 'after' => $a];
            }
        }

        return new self($changes !== [], $changes);
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string> $path
     */
    private static function pathGet(array $data, array $path): mixed
    {
        $cur = $data;
        foreach ($path as $segment) {
            if (! is_array($cur) || ! array_key_exists($segment, $cur)) {
                return null;
            }
            $cur = $cur[$segment];
        }

        return $cur;
    }

    /**
     * @return array{changed: bool, changes: list<array{field: string, before: mixed, after: mixed}>}
     */
    public function toArray(): array
    {
        return [
            'changed' => $this->changed,
            'changes' => $this->changes,
        ];
    }
}
