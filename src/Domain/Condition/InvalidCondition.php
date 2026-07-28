<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Condition;

use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Placeholder for unknown / malformed condition definitions.
 */
final readonly class InvalidCondition implements Condition
{
    public function __construct(
        private ConditionType $declaredType,
        private string $message,
        private ConditionReasonCode $reasonCode = ConditionReasonCode::InvalidCondition,
    ) {
    }

    public function type(): ConditionType
    {
        return $this->declaredType;
    }

    public function evaluate(RequestContext $context): ConditionResult
    {
        unset($context);

        return ConditionResult::invalid($this->declaredType, $this->message, $this->reasonCode);
    }
}
