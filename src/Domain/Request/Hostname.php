<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Request;

/**
 * Normalized hostname (lowercase, port stripped, optional IDN ASCII).
 * Semantics mirror ScopeMatcher::normalizeHost — keep in sync.
 */
final readonly class Hostname
{
    private function __construct(public string $value)
    {
    }

    public static function fromString(string $host): self
    {
        return new self(self::normalize($host));
    }

    public static function normalize(string $host): string
    {
        $host = strtolower(trim($host));
        $host = preg_replace('/:\d+$/', '', $host) ?? $host;
        if (function_exists('idn_to_ascii')) {
            $ascii = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if (is_string($ascii) && $ascii !== '') {
                $host = strtolower($ascii);
            }
        }

        return $host;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
