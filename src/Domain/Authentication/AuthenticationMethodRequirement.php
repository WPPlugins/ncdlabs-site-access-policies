<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Authentication;

/**
 * Per-method requirement slice passed to AuthenticationMethod::evaluate.
 *
 * @param array<string, mixed> $settings Safe configuration only.
 */
final readonly class AuthenticationMethodRequirement
{
    /**
     * @param array<string, mixed> $settings
     */
    public function __construct(
        public AuthenticationMethodId $methodId,
        public AuthenticationLogic $logic,
        public ?int $policyId,
        public ?int $passwordId = null,
        public array $settings = [],
    ) {
    }
}
