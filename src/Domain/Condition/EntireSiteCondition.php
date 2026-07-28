<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Condition;

use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Always matches. Entire-site / site-wide policies.
 */
final readonly class EntireSiteCondition implements Condition
{
    public function type(): ConditionType
    {
        return ConditionType::EntireSite;
    }

    public function evaluate(RequestContext $context): ConditionResult
    {
        return ConditionResult::matched(
            ConditionType::EntireSite,
            ConditionReasonCode::EntireSiteMatch,
            [
                'strategy' => 'entire_site',
                'host' => $context->hostname->value,
                'path' => $context->path->value,
            ],
            [
                'host' => $context->hostname->value,
                'path' => $context->path->value,
            ],
        );
    }
}
