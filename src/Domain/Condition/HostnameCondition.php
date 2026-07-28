<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Condition;

use WPAccessPolicyManager\Domain\Condition\Support\HostnamePattern;
use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Exact or wildcard hostname match (legacy ScopeMatcher semantics).
 */
final class HostnameCondition implements Condition
{
    private readonly HostnamePattern $compiled;

    public function __construct(
        private readonly string $pattern,
    ) {
        $this->compiled = HostnamePattern::compile($pattern);
    }

    public function type(): ConditionType
    {
        return ConditionType::Hostname;
    }

    public function evaluate(RequestContext $context): ConditionResult
    {
        $host = $context->hostname->value;
        $ok = $this->compiled->matches($host);
        $reason = $ok
            ? ($this->compiled->isWildcard() ? ConditionReasonCode::HostWildcardMatch : ConditionReasonCode::HostExactMatch)
            : ConditionReasonCode::HostNoMatch;

        $diagnostics = [
            'strategy' => $this->compiled->isWildcard() ? 'wildcard_hostname' : 'exact_hostname',
            'input_host' => $host,
            'pattern' => $this->pattern,
            'normalized_pattern' => $this->compiled->normalizedPattern(),
            'wildcard' => $this->compiled->isWildcard(),
        ];
        $normalized = [
            'host' => $host,
            'pattern' => $this->compiled->normalizedPattern(),
        ];

        return $ok
            ? ConditionResult::matched(ConditionType::Hostname, $reason, $diagnostics, $normalized)
            : ConditionResult::notMatched(ConditionType::Hostname, $reason, $diagnostics, $normalized);
    }
}
