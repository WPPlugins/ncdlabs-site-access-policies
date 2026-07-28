<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Condition;

use WPAccessPolicyManager\Domain\Condition\Condition;
use WPAccessPolicyManager\Domain\Condition\ConditionDefinition;

/**
 * Builds an executable Condition from a persisted definition.
 */
interface ConditionFactory
{
    public function supports(ConditionDefinition $definition): bool;

    public function create(ConditionDefinition $definition): Condition;
}
