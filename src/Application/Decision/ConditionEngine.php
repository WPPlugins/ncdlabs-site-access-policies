<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Decision;

use WPAccessPolicyManager\Domain\Condition\ConditionSet;
use WPAccessPolicyManager\Domain\Decision\ConditionSetResult;
use WPAccessPolicyManager\Domain\Request\RequestContext;

interface ConditionEngine
{
    public function evaluate(ConditionSet $conditions, RequestContext $context): ConditionSetResult;
}
