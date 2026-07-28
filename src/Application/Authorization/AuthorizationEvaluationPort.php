<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Authorization;

use WPAccessPolicyManager\Domain\Decision\AuthorizationResult;
use WPAccessPolicyManager\Domain\Policy\PolicySnapshot;
use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Port used by PolicyEvaluator for WordPress-login candidate authorization.
 * Production binds AuthorizationManagerEvaluationAdapter.
 */
interface AuthorizationEvaluationPort
{
    public function evaluateForWordpressLogin(
        PolicySnapshot $policy,
        RequestContext $context,
    ): AuthorizationResult;
}
