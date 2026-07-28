<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Request;

final readonly class SessionState
{
    public function __construct(
        public bool $cookiePresent,
        public bool $validForMatchedPolicy,
        public ?int $boundPolicyId,
        public string $sessionType,
    ) {
    }

    public static function empty(): self
    {
        return new self(false, false, null, '');
    }
}
