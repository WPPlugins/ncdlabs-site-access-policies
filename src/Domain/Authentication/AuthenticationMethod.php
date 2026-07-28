<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Authentication;

use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Evaluates one configured authentication method passively (no crypto submission).
 */
interface AuthenticationMethod
{
    public function id(): AuthenticationMethodId;

    public function supports(AuthenticationMethodRequirement $requirement): bool;

    public function evaluate(
        AuthenticationMethodRequirement $requirement,
        RequestContext $context,
    ): AuthenticationMethodResult;

    public function capabilities(): AuthenticationMethodCapabilities;
}
