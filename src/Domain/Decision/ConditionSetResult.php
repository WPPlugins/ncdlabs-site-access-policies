<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Decision;

use WPAccessPolicyManager\Domain\Condition\ConditionComposition;
use WPAccessPolicyManager\Domain\Condition\ConditionReasonCode;
use WPAccessPolicyManager\Domain\Condition\ConditionResult;

/**
 * Aggregate result for a ConditionSet evaluation.
 *
 * @param list<ConditionResult> $results
 * @param array<string, mixed> $diagnostics
 */
final readonly class ConditionSetResult
{
    /**
     * @param list<ConditionResult> $results
     * @param array<string, mixed> $diagnostics
     */
    public function __construct(
        public bool $matched,
        public ConditionComposition $composition,
        public array $results,
        public ConditionReasonCode $reasonCode,
        public array $diagnostics = [],
    ) {
    }
}
