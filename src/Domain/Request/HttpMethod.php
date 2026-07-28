<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Request;

use WPAccessPolicyManager\Domain\Exception\InvalidDomainValueException;

final readonly class HttpMethod
{
    private const ALLOWED = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'];

    private function __construct(public string $value)
    {
    }

    public static function fromString(string $method): self
    {
        $normalized = strtoupper(trim($method));
        if ($normalized === '') {
            $normalized = 'GET';
        }
        if (! in_array($normalized, self::ALLOWED, true) && ! preg_match('/^[A-Z][A-Z0-9-]{0,31}$/', $normalized)) {
            throw new InvalidDomainValueException('Invalid HTTP method.');
        }

        return new self($normalized);
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
