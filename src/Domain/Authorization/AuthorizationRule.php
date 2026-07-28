<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Authorization;

use WPAccessPolicyManager\Domain\Decision\AuthenticationDecision;
use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Evaluates one authorization rule / predicate against identity context.
 * Side-effect free; no UI, sessions, or WordPress globals.
 */
interface AuthorizationRule
{
    public function id(): AuthorizationRuleId;

    public function supports(AuthorizationRuleRequirement $requirement): bool;

    public function evaluate(
        AuthorizationRuleRequirement $requirement,
        AuthorizationIdentity $identity,
        AuthenticationDecision $authentication,
        RequestContext $context,
    ): AuthorizationRuleResult;
}
