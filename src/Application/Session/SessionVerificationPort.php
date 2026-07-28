<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Session;

use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Infrastructure verifies plugin sessions; Domain never talks to cookies/DB.
 */
interface SessionVerificationPort
{
    public function isValidForPolicy(RequestContext $context, int $policyId): bool;
}
