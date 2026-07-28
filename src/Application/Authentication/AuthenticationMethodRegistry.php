<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Authentication;

use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethod;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethodId;

/**
 * Resolves AuthenticationMethod implementations by stable ID.
 */
final class AuthenticationMethodRegistry
{
    /** @var array<string, AuthenticationMethod> */
    private array $methods = [];

    /**
     * @param list<AuthenticationMethod> $methods
     */
    public function __construct(array $methods = [])
    {
        foreach ($methods as $method) {
            $this->register($method);
        }
    }

    public function register(AuthenticationMethod $method): void
    {
        $id = $method->id()->value;
        if (isset($this->methods[$id])) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message is not HTML output
            throw new \InvalidArgumentException('Duplicate authentication method registration: ' . $id);
        }
        $this->methods[$id] = $method;
    }

    public function has(AuthenticationMethodId $id): bool
    {
        return isset($this->methods[$id->value]);
    }

    public function get(AuthenticationMethodId $id): ?AuthenticationMethod
    {
        return $this->methods[$id->value] ?? null;
    }

    /**
     * @return list<AuthenticationMethod>
     */
    public function all(): array
    {
        return array_values($this->methods);
    }

    /**
     * Deterministic evaluation order for configured IDs.
     * wordpress_login → password → passkey → remaining alpha by value.
     *
     * @param list<AuthenticationMethodId> $ids
     * @return list<AuthenticationMethodId>
     */
    public function sortForEvaluation(array $ids): array
    {
        $priority = [
            AuthenticationMethodId::WordpressLogin->value => 10,
            AuthenticationMethodId::Password->value => 20,
            AuthenticationMethodId::Passkey->value => 30,
        ];

        usort($ids, static function (AuthenticationMethodId $a, AuthenticationMethodId $b) use ($priority): int {
            $pa = $priority[$a->value] ?? 100;
            $pb = $priority[$b->value] ?? 100;
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }

            return $a->value <=> $b->value;
        });

        return $ids;
    }
}
