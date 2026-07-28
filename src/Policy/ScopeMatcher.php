<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Policy;

use WPAccessPolicyManager\Domain\Condition\Support\HostnamePattern;
use WPAccessPolicyManager\Domain\Condition\Support\PathPattern;
use WPAccessPolicyManager\Domain\Policy\ScopeType;
use WPAccessPolicyManager\Domain\Request\Hostname;
use WPAccessPolicyManager\Domain\Request\RequestPath;

/**
 * Compiles hostname/path wildcards into safe anchored patterns.
 * Administrators never write regular expressions.
 *
 * Matching semantics are shared with the Condition Engine via HostnamePattern / PathPattern.
 * Prefer ConditionEngine for live evaluation; this class remains for admin validate/examples.
 */
final class ScopeMatcher
{
    public function matches(array $policy, string $host, string $path): bool
    {
        $value = (string) ($policy['scope_value'] ?? '');
        $type = ScopeType::mapSetupAlias((string) ($policy['scope_type'] ?? ''), $value);
        $host = $this->normalizeHost($host);
        $path = $this->normalizePath($path);

        return match ($type) {
            'entire_site' => true,
            'exact_hostname' => $host === $this->normalizeHost($value),
            'wildcard_hostname' => HostnamePattern::compile($value)->matches($host),
            'exact_path' => $path === $this->normalizePath($value),
            'wildcard_path' => PathPattern::compile($value)->matches($path),
            'hostname_and_path' => $this->matchHostAndPath($value, $host, $path),
            default => false,
        };
    }

    public function validate(string $scopeType, string $scopeValue): array
    {
        $errors = [];
        $scopeType = ScopeType::mapSetupAlias($scopeType, $scopeValue);

        if ($scopeType === 'entire_site') {
            return $errors;
        }

        if ($scopeValue === '') {
            $errors[] = 'Scope value is required.';

            return $errors;
        }

        if (str_contains($scopeValue, '(?') || str_contains($scopeValue, '++') || preg_match('/\(\?[^)]*\)/', $scopeValue)) {
            $errors[] = 'Invalid wildcard syntax.';
        }

        if (in_array($scopeType, ['wildcard_hostname', 'wildcard_path', 'hostname_and_path'], true)) {
            if (substr_count($scopeValue, '*') > 2) {
                $errors[] = 'Overly broad wildcards are not allowed.';
            }
        }

        if (in_array($scopeType, ['exact_hostname', 'wildcard_hostname'], true) && str_contains($scopeValue, '/')) {
            $errors[] = 'Hostname scopes cannot include a path. Use hostname and path combination.';
        }

        if (in_array($scopeType, ['exact_path', 'wildcard_path'], true) && ! str_starts_with($scopeValue, '/')) {
            $errors[] = 'Path scopes must start with /.';
        }

        return $errors;
    }

    public function examples(string $scopeType, string $scopeValue): array
    {
        $scopeType = ScopeType::mapSetupAlias($scopeType, $scopeValue);

        return match ($scopeType) {
            'entire_site' => ['Any host and path on this site'],
            'exact_hostname' => [$this->normalizeHost($scopeValue)],
            'wildcard_hostname' => [
                str_replace('*', 'staging', $scopeValue),
                str_replace('*', 'preview', $scopeValue),
            ],
            'exact_path' => [$this->normalizePath($scopeValue)],
            'wildcard_path' => [
                rtrim(str_replace('*', 'docs', $scopeValue), '/'),
                rtrim(str_replace('*', 'files/report.pdf', $scopeValue), '/'),
            ],
            'hostname_and_path' => [$scopeValue],
            default => [],
        };
    }

    public function normalizeHost(string $host): string
    {
        return Hostname::normalize($host);
    }

    public function normalizePath(string $path): string
    {
        return RequestPath::normalize($path);
    }

    private function matchHostAndPath(string $value, string $host, string $path): bool
    {
        $value = trim($value);
        $slash = strpos($value, '/');
        if ($slash === false) {
            return false;
        }

        $hostPart = substr($value, 0, $slash);
        $pathPart = substr($value, $slash);

        $hostOk = str_contains($hostPart, '*')
            ? HostnamePattern::compile($hostPart)->matches($host)
            : $this->normalizeHost($hostPart) === $host;

        $pathOk = str_contains($pathPart, '*')
            ? PathPattern::compile($pathPart)->matches($path)
            : $this->normalizePath($pathPart) === $path;

        return $hostOk && $pathOk;
    }
}
