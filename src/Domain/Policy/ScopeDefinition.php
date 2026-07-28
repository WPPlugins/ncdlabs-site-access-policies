<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Policy;

use WPAccessPolicyManager\Domain\Condition\ConditionDefinition;
use WPAccessPolicyManager\Domain\Condition\ConditionType;

/**
 * Immutable scope for evaluation. Conditions mirror persisted scope_type/value.
 */
final readonly class ScopeDefinition
{
    /**
     * @param list<ConditionDefinition> $conditions
     */
    public function __construct(
        public ScopeType $type,
        public string $value,
        public array $conditions = [],
        public bool $unknownPersistedType = false,
        public string $rawPersistedType = '',
    ) {
    }

    public static function entireSite(): self
    {
        return new self(
            ScopeType::EntireSite,
            '',
            [new ConditionDefinition(ConditionType::EntireSite, [])],
        );
    }

    public function isEntireSite(): bool
    {
        return $this->type === ScopeType::EntireSite && ! $this->unknownPersistedType;
    }
}
