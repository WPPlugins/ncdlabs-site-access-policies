<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Policy;

/**
 * Lightweight policy identifier. Prefer int id for existing DB rows; uuid is stable externally.
 */
final readonly class PolicyId
{
    public function __construct(
        public int $id,
        public string $uuid = '',
    ) {
    }
}
