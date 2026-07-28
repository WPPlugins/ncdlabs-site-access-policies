<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Authorization;

/**
 * Leaf-level requirement slice for AuthorizationRule::evaluate.
 *
 * @param array<string, mixed> $params Safe configuration only.
 */
final readonly class AuthorizationRuleRequirement
{
    /**
     * @param array<string, mixed> $params
     */
    public function __construct(
        public AuthorizationRuleId $ruleId,
        public array $params = [],
    ) {
    }
}
