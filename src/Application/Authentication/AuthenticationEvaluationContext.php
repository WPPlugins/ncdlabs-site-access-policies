<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Authentication;

/**
 * Per-request evaluation metadata that is not part of AuthenticationRequirement.
 * policyId is used for session binding; authorizationAllowAll for public-allow.
 */
final readonly class AuthenticationEvaluationContext
{
    public function __construct(
        public int $policyId = 0,
        public bool $authorizationAllowAll = false,
    ) {
    }

    public static function anonymous(): self
    {
        return new self(0, false);
    }
}
