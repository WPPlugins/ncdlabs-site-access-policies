<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Request;

/**
 * WordPress identity snapshot for evaluation (already resolved by adapters).
 */
final readonly class UserIdentity
{
    /**
     * @param list<string> $roles
     * @param list<string> $capabilities
     */
    public function __construct(
        public bool $isLoggedIn,
        public ?int $userId,
        public string $email,
        public string $emailDomain,
        public array $roles,
        public array $capabilities,
    ) {
    }

    public static function guest(): self
    {
        return new self(false, null, '', '', [], []);
    }
}
