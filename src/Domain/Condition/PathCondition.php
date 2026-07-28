<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Condition;

use WPAccessPolicyManager\Domain\Condition\Support\PathPattern;
use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Exact or wildcard path match (legacy ScopeMatcher semantics).
 */
final class PathCondition implements Condition
{
    private readonly PathPattern $compiled;

    public function __construct(
        private readonly string $pattern,
    ) {
        $this->compiled = PathPattern::compile($pattern);
    }

    public function type(): ConditionType
    {
        return ConditionType::Path;
    }

    public function evaluate(RequestContext $context): ConditionResult
    {
        $path = $context->path->value;
        $ok = $this->compiled->matches($path);
        $reason = $ok
            ? ($this->compiled->isWildcard() ? ConditionReasonCode::PathWildcardMatch : ConditionReasonCode::PathExactMatch)
            : ConditionReasonCode::PathNoMatch;

        $diagnostics = [
            'strategy' => $this->compiled->isWildcard() ? 'wildcard_path' : 'exact_path',
            'input_path' => $path,
            'pattern' => $this->pattern,
            'normalized_pattern' => $this->compiled->normalizedPattern(),
            'wildcard' => $this->compiled->isWildcard(),
        ];
        $normalized = [
            'path' => $path,
            'pattern' => $this->compiled->normalizedPattern(),
        ];

        return $ok
            ? ConditionResult::matched(ConditionType::Path, $reason, $diagnostics, $normalized)
            : ConditionResult::notMatched(ConditionType::Path, $reason, $diagnostics, $normalized);
    }
}
