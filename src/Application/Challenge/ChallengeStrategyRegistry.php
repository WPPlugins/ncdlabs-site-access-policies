<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Challenge;

use WPAccessPolicyManager\Domain\Challenge\ChallengeStrategy;
use WPAccessPolicyManager\Domain\Challenge\ChallengeStrategyId;

/**
 * Resolves ChallengeStrategy implementations by stable ID.
 * Selection order is registration order (documented in Challenge Manager docs).
 */
final class ChallengeStrategyRegistry
{
    /** @var list<ChallengeStrategy> */
    private array $strategies = [];

    /** @var array<string, ChallengeStrategy> */
    private array $byId = [];

    /**
     * @param list<ChallengeStrategy> $strategies
     */
    public function __construct(array $strategies = [])
    {
        foreach ($strategies as $strategy) {
            $this->register($strategy);
        }
    }

    public function register(ChallengeStrategy $strategy): void
    {
        $id = $strategy->id()->value;
        if (isset($this->byId[$id])) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message is not HTML output
            throw new \InvalidArgumentException('Duplicate challenge strategy registration: ' . $id);
        }
        $this->byId[$id] = $strategy;
        $this->strategies[] = $strategy;
    }

    public function has(ChallengeStrategyId $id): bool
    {
        return isset($this->byId[$id->value]);
    }

    public function get(ChallengeStrategyId $id): ?ChallengeStrategy
    {
        return $this->byId[$id->value] ?? null;
    }

    /**
     * Deterministic evaluation order.
     *
     * @return list<ChallengeStrategy>
     */
    public function allInOrder(): array
    {
        return $this->strategies;
    }
}
