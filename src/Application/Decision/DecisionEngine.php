<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Decision;

use WPAccessPolicyManager\Domain\Decision\AccessDecision;
use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Top-level access decision orchestration.
 */
interface DecisionEngine
{
    public function decide(RequestContext $context): AccessDecision;
}
