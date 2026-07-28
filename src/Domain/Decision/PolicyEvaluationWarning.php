<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Decision;

final readonly class PolicyEvaluationWarning
{
    public function __construct(
        public string $code,
        public string $message,
        public string $field = '',
    ) {
    }
}
