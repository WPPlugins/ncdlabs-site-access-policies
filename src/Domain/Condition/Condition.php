<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Condition;

use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Executable, immutable, side-effect-free policy condition.
 */
interface Condition
{
    public function type(): ConditionType;

    public function evaluate(RequestContext $context): ConditionResult;
}
