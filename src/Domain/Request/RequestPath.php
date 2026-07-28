<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Request;

/**
 * Normalized request path (leading slash, no query, collapsed slashes, no trailing slash except root).
 * Semantics mirror ScopeMatcher::normalizePath — keep in sync.
 */
final readonly class RequestPath
{
    private function __construct(public string $value)
    {
    }

    public static function fromString(string $path): self
    {
        return new self(self::normalize($path));
    }

    public static function normalize(string $path): string
    {
        $path = self::stripToPath($path);
        $path = rawurldecode($path);
        $path = '/' . ltrim($path, '/');
        $path = preg_replace('#/+#', '/', $path) ?? $path;
        if ($path !== '/' && str_ends_with($path, '/')) {
            $path = rtrim($path, '/');
        }

        return $path;
    }

    /**
     * Pure-PHP equivalent of parse_url(..., PHP_URL_PATH) for Domain (no WordPress).
     */
    private static function stripToPath(string $path): string
    {
        $hash = strpos($path, '#');
        if ($hash !== false) {
            $path = substr($path, 0, $hash);
        }
        $query = strpos($path, '?');
        if ($query !== false) {
            $path = substr($path, 0, $query);
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $path) === 1) {
            $path = (string) preg_replace('#^[a-z][a-z0-9+.-]*://[^/]*#i', '', $path);
        }

        return $path === '' ? '/' : $path;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
