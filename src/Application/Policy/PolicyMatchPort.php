<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Policy;

use WPAccessPolicyManager\Domain\Policy\PolicySnapshot;
use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Policy scope matching for the evaluation pipeline.
 */
interface PolicyMatchPort
{
    public function matches(PolicySnapshot $policy, RequestContext $context): bool;
}
