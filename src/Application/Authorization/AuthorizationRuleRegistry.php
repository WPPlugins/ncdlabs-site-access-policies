<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Authorization;

use WPAccessPolicyManager\Domain\Authorization\AuthorizationIdentity;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRule;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRuleId;

/**
 * Resolves AuthorizationRule implementations by stable ID.
 */
final class AuthorizationRuleRegistry
{
    /** @var array<string, AuthorizationRule> */
    private array $rules = [];

    /**
     * @param list<AuthorizationRule> $rules
     */
    public function __construct(array $rules = [])
    {
        foreach ($rules as $rule) {
            $this->register($rule);
        }
    }

    public function register(AuthorizationRule $rule): void
    {
        $id = $rule->id()->value;
        if (isset($this->rules[$id])) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message is not HTML output
            throw new \InvalidArgumentException('Duplicate authorization rule registration: ' . $id);
        }
        $this->rules[$id] = $rule;
    }

    public function has(AuthorizationRuleId $id): bool
    {
        return isset($this->rules[$id->value]);
    }

    public function get(AuthorizationRuleId $id): ?AuthorizationRule
    {
        return $this->rules[$id->value] ?? null;
    }

    /**
     * @return list<AuthorizationRule>
     */
    public function all(): array
    {
        return array_values($this->rules);
    }
}
