<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Exception;

/**
 * Persisted policy data cannot be mapped safely to an evaluation snapshot.
 * Presentation must not leak message text to visitors.
 */
final class InvalidPersistedPolicyException extends \RuntimeException
{
    /** @param list<string> $diagnostics */
    public function __construct(
        string $message,
        private readonly array $diagnostics = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /** @return list<string> */
    public function diagnostics(): array
    {
        return $this->diagnostics;
    }
}
