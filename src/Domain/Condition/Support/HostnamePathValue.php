<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Condition\Support;

use WPAccessPolicyManager\Domain\Request\Hostname;
use WPAccessPolicyManager\Domain\Request\RequestPath;

/**
 * Parsed hostname+path scope value (host/path…) shared by ScopeMatcher and HostnameAndPathCondition.
 */
final class HostnamePathValue
{
    private function __construct(
        public readonly string $raw,
        public readonly string $hostPart,
        public readonly string $pathPart,
        public readonly bool $valid,
        public readonly bool $hostWildcard,
        public readonly bool $pathWildcard,
        private readonly ?HostnamePattern $hostPattern,
        private readonly ?PathPattern $pathPattern,
    ) {
    }

    public static function parse(string $value): self
    {
        $trimmed = trim($value);
        $slash = strpos($trimmed, '/');
        if ($slash === false) {
            return new self($trimmed, $trimmed, '', false, false, false, null, null);
        }

        $hostPart = substr($trimmed, 0, $slash);
        $pathPart = substr($trimmed, $slash);
        $hostWildcard = str_contains($hostPart, '*');
        $pathWildcard = str_contains($pathPart, '*');

        return new self(
            $trimmed,
            $hostPart,
            $pathPart,
            $pathPart !== '',
            $hostWildcard,
            $pathWildcard,
            HostnamePattern::compile($hostPart),
            PathPattern::compile($pathPart),
        );
    }

    public function matches(string $host, string $path): bool
    {
        if (! $this->valid || $this->hostPattern === null || $this->pathPattern === null) {
            return false;
        }

        $hostOk = $this->hostWildcard
            ? $this->hostPattern->matches($host)
            : Hostname::normalize($this->hostPart) === $host;

        $pathOk = $this->pathWildcard
            ? $this->pathPattern->matches($path)
            : RequestPath::normalize($this->pathPart) === $path;

        return $hostOk && $pathOk;
    }

    public function hostPattern(): ?HostnamePattern
    {
        return $this->hostPattern;
    }

    public function pathPattern(): ?PathPattern
    {
        return $this->pathPattern;
    }
}
