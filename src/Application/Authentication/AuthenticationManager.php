<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Authentication;

use WPAccessPolicyManager\Domain\Authentication\AuthenticationRequirement;
use WPAccessPolicyManager\Domain\Decision\AuthenticationDecision;
use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Centralized passive authentication evaluation (no credential submission).
 */
interface AuthenticationManager
{
    public function evaluate(
        AuthenticationRequirement $requirement,
        RequestContext $context,
        AuthenticationEvaluationContext $evaluationContext = new AuthenticationEvaluationContext(),
    ): AuthenticationDecision;
}
