<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Condition;

/**
 * Composition contract for future ConditionEngine (AND/OR). Nested groups deferred.
 *
 * @param list<ConditionDefinition> $conditions
 */
final readonly class ConditionSet
{
    /**
     * @param list<ConditionDefinition> $conditions
     */
    public function __construct(
        public ConditionComposition $composition,
        public array $conditions,
    ) {
    }

    public static function emptyAll(): self
    {
        return new self(ConditionComposition::All, []);
    }
}
