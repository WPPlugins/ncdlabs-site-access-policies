<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Condition\Support;

use WPAccessPolicyManager\Domain\Request\RequestPath;

/**
 * Compiled path wildcard/exact patterns with process-local regex cache.
 * Semantics match legacy ScopeMatcher (* → .*, path normalized before compile).
 */
final class PathPattern
{
    /** @var array<string, self> */
    private static array $cache = [];

    private const MAX_CACHE_ENTRIES = 256;

    private function __construct(
        private readonly string $pattern,
        private readonly string $normalizedPattern,
        private readonly bool $wildcard,
        private readonly string $regex,
    ) {
    }

    public static function compile(string $pattern): self
    {
        $key = 'p:' . $pattern;
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        if (count(self::$cache) >= self::MAX_CACHE_ENTRIES) {
            array_shift(self::$cache);
        }

        $normalized = RequestPath::normalize(str_replace('*', '__WILDCARD__', $pattern));
        $normalized = str_replace('__WILDCARD__', '*', $normalized);
        $wildcard = str_contains($normalized, '*');
        $escaped = preg_quote($normalized, '/');
        $escaped = str_replace('\*', '.*', $escaped);
        $regex = '/^' . $escaped . '$/';

        return self::$cache[$key] = new self($pattern, $normalized, $wildcard, $regex);
    }

    public function matches(string $path): bool
    {
        $normalizedPath = RequestPath::normalize($path);
        if (! $this->wildcard) {
            return $normalizedPath === $this->normalizedPattern;
        }

        return (bool) preg_match($this->regex, $normalizedPath);
    }

    public function isWildcard(): bool
    {
        return $this->wildcard;
    }

    public function normalizedPattern(): string
    {
        return $this->normalizedPattern;
    }

    public function regex(): string
    {
        return $this->regex;
    }

    /** @internal tests */
    public static function clearCache(): void
    {
        self::$cache = [];
    }
}
