<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Condition;

use WPAccessPolicyManager\Domain\Condition\Support\HostnamePathValue;
use WPAccessPolicyManager\Domain\Request\Hostname;
use WPAccessPolicyManager\Domain\Request\RequestContext;
use WPAccessPolicyManager\Domain\Request\RequestPath;

/**
 * Combined host + path (value format host/path… as in ScopeMatcher).
 */
final class HostnameAndPathCondition implements Condition
{
    private readonly HostnamePathValue $parsed;

    public function __construct(
        private readonly string $value,
    ) {
        $this->parsed = HostnamePathValue::parse($value);
    }

    public function type(): ConditionType
    {
        return ConditionType::HostnameAndPath;
    }

    public function evaluate(RequestContext $context): ConditionResult
    {
        $host = $context->hostname->value;
        $path = $context->path->value;
        $hostPattern = $this->parsed->hostPattern();
        $pathPattern = $this->parsed->pathPattern();

        if (! $this->parsed->valid || $hostPattern === null || $pathPattern === null) {
            return ConditionResult::invalid(
                ConditionType::HostnameAndPath,
                'hostname_and_path value must include a path starting with /.',
                ConditionReasonCode::InvalidCondition,
                ['value' => $this->value],
            );
        }

        $hostOk = $this->parsed->hostWildcard
            ? $hostPattern->matches($host)
            : Hostname::normalize($this->parsed->hostPart) === $host;

        $pathOk = $this->parsed->pathWildcard
            ? $pathPattern->matches($path)
            : RequestPath::normalize($this->parsed->pathPart) === $path;

        $ok = $hostOk && $pathOk;
        $diagnostics = [
            'strategy' => 'hostname_and_path',
            'value' => $this->value,
            'input_host' => $host,
            'input_path' => $path,
            'host_part' => $this->parsed->hostPart,
            'path_part' => $this->parsed->pathPart,
            'host_ok' => $hostOk,
            'path_ok' => $pathOk,
            'host_wildcard' => $this->parsed->hostWildcard,
            'path_wildcard' => $this->parsed->pathWildcard,
        ];
        $normalized = [
            'host' => $host,
            'path' => $path,
            'host_pattern' => $hostPattern->normalizedPattern(),
            'path_pattern' => $pathPattern->normalizedPattern(),
        ];

        return $ok
            ? ConditionResult::matched(
                ConditionType::HostnameAndPath,
                ConditionReasonCode::CombinedMatch,
                $diagnostics,
                $normalized,
            )
            : ConditionResult::notMatched(
                ConditionType::HostnameAndPath,
                ConditionReasonCode::CombinedFailed,
                $diagnostics,
                $normalized,
            );
    }
}
