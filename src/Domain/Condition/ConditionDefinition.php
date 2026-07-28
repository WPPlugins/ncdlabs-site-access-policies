<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Condition;

/**
 * Data-only condition definition for ConditionEngine evaluation.
 *
 * @param array<string, mixed> $params
 */
final readonly class ConditionDefinition
{
    /**
     * @param array<string, mixed> $params
     */
    public function __construct(
        public ConditionType $type,
        public array $params = [],
        public bool $negated = false,
    ) {
    }
}
