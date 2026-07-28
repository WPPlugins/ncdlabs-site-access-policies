<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Request;

final readonly class IpAddress
{
    private function __construct(public string $value)
    {
    }

    public static function fromString(string $ip): self
    {
        return new self(trim($ip));
    }

    public function isEmpty(): bool
    {
        return $this->value === '';
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
