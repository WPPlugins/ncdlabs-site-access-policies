<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Decision;

final readonly class PolicyMatchResult
{
    public function __construct(
        public PolicyMatchStatus $status,
        public ?int $policyId,
        public string $policyName,
        public bool $isDefault,
        public bool $observeOnly,
    ) {
    }

    public static function none(): self
    {
        return new self(PolicyMatchStatus::NotMatched, null, '', false, false);
    }
}
