<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Policy;

use WPAccessPolicyManager\Domain\Decision\PolicyEvaluationResult;
use WPAccessPolicyManager\Domain\Policy\PolicySnapshot;
use WPAccessPolicyManager\Domain\Request\RequestContext;

interface PolicyEvaluator
{
    public function evaluate(PolicySnapshot $policy, RequestContext $context): PolicyEvaluationResult;
}
