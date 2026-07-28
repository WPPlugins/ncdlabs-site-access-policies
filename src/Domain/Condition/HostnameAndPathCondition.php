<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Condition;

use WPAccessPolicyManager\Domain\Condition\Support\HostnamePattern;
use WPAccessPolicyManager\Domain\Condition\Support\PathPattern;
use WPAccessPolicyManager\Domain\Request\Hostname;
use WPAccessPolicyManager\Domain\Request\RequestContext;
use WPAccessPolicyManager\Domain\Request\RequestPath;

/**
 * Combined host + path (value format host/path… as in ScopeMatcher).
 */
final class HostnameAndPathCondition implements Condition
{
    private readonly string $hostPart;

    private readonly string $pathPart;

    private readonly ?HostnamePattern $hostPattern;

    private readonly ?PathPattern $pathPattern;

    private readonly bool $hostWildcard;

    private readonly bool $pathWildcard;

    public function __construct(
        private readonly string $value,
    ) {
        $trimmed = trim($value);
        $slash = strpos($trimmed, '/');
        if ($slash === false) {
            $this->hostPart = $trimmed;
            $this->pathPart = '';
            $this->hostPattern = null;
            $this->pathPattern = null;
            $this->hostWildcard = false;
            $this->pathWildcard = false;

            return;
        }

        $this->hostPart = substr($trimmed, 0, $slash);
        $this->pathPart = substr($trimmed, $slash);
        $this->hostWildcard = str_contains($this->hostPart, '*');
        $this->pathWildcard = str_contains($this->pathPart, '*');
        $this->hostPattern = HostnamePattern::compile($this->hostPart);
        $this->pathPattern = PathPattern::compile($this->pathPart);
    }

    public function type(): ConditionType
    {
        return ConditionType::HostnameAndPath;
    }

    public function evaluate(RequestContext $context): ConditionResult
    {
        $host = $context->hostname->value;
        $path = $context->path->value;

        if ($this->hostPattern === null || $this->pathPattern === null || $this->pathPart === '') {
            return ConditionResult::invalid(
                ConditionType::HostnameAndPath,
                'hostname_and_path value must include a path starting with /.',
                ConditionReasonCode::InvalidCondition,
                ['value' => $this->value],
            );
        }

        $hostOk = $this->hostWildcard
            ? $this->hostPattern->matches($host)
            : Hostname::normalize($this->hostPart) === $host;

        $pathOk = $this->pathWildcard
            ? $this->pathPattern->matches($path)
            : RequestPath::normalize($this->pathPart) === $path;

        $ok = $hostOk && $pathOk;
        $diagnostics = [
            'strategy' => 'hostname_and_path',
            'value' => $this->value,
            'input_host' => $host,
            'input_path' => $path,
            'host_part' => $this->hostPart,
            'path_part' => $this->pathPart,
            'host_ok' => $hostOk,
            'path_ok' => $pathOk,
            'host_wildcard' => $this->hostWildcard,
            'path_wildcard' => $this->pathWildcard,
        ];
        $normalized = [
            'host' => $host,
            'path' => $path,
            'host_pattern' => $this->hostPattern->normalizedPattern(),
            'path_pattern' => $this->pathPattern->normalizedPattern(),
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
