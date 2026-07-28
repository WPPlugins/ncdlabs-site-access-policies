<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Authentication;

/**
 * Maps persisted auth_methods + auth_mode without inventing unsupported combinations.
 */
final readonly class AuthenticationRequirement
{
    /**
     * @param list<AuthenticationMethodId> $methods
     * @param list<string> $unknownMethods Persisted method strings not in AuthenticationMethodId
     */
    public function __construct(
        public array $methods,
        public AuthenticationLogic $logic,
        public ?int $passwordId,
        public array $unknownMethods = [],
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->methods === [] && $this->unknownMethods === [];
    }

    public function allows(AuthenticationMethodId $method): bool
    {
        if ($this->methods === []) {
            return true;
        }

        return in_array($method, $this->methods, true);
    }

    public function requiresAll(): bool
    {
        return $this->logic === AuthenticationLogic::All && $this->methods !== [];
    }
}
