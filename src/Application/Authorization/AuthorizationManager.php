<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Authorization;

use WPAccessPolicyManager\Domain\Authorization\AuthorizationRequirement;
use WPAccessPolicyManager\Domain\Decision\AuthenticationDecision;
use WPAccessPolicyManager\Domain\Decision\AuthorizationDecision;
use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Centralized authorization evaluation (no sessions, UI, or redirects).
 */
interface AuthorizationManager
{
    public function evaluate(
        AuthorizationRequirement $requirement,
        AuthenticationDecision $authentication,
        RequestContext $context,
    ): AuthorizationDecision;
}
