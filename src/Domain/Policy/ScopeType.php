<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Policy;

enum ScopeType: string
{
    case EntireSite = 'entire_site';
    case ExactHostname = 'exact_hostname';
    case WildcardHostname = 'wildcard_hostname';
    case ExactPath = 'exact_path';
    case WildcardPath = 'wildcard_path';
    case HostnameAndPath = 'hostname_and_path';

    /**
     * Setup wizard axis ids (`path` / `hostname` / `hostname_path`) → engine vocabulary.
     * Exact vs wildcard for path/hostname follows whether the value contains `*`.
     */
    public static function mapSetupAlias(string $type, string $scopeValue = ''): string
    {
        return match ($type) {
            'path' => str_contains($scopeValue, '*') ? self::WildcardPath->value : self::ExactPath->value,
            'hostname' => str_contains($scopeValue, '*') ? self::WildcardHostname->value : self::ExactHostname->value,
            'hostname_path' => self::HostnameAndPath->value,
            default => $type,
        };
    }

    /**
     * Unknown persisted types return null (matcher treats as non-match).
     */
    public static function tryFromPersisted(string $value, string $scopeValue = ''): ?self
    {
        return self::tryFrom(self::mapSetupAlias($value, $scopeValue));
    }
}
