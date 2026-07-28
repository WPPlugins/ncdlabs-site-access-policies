<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Request;

/**
 * Immutable normalized evaluation input. Never reads WordPress globals.
 */
final readonly class RequestContext
{
    /**
     * @param array<string, string> $headers
     * @param array<string, string> $cookies
     * @param array<string, string> $query
     */
    public function __construct(
        public Hostname $hostname,
        public RequestPath $path,
        public string $requestUri,
        public HttpMethod $method,
        public string $scheme,
        public ?int $port,
        public array $query,
        public array $headers,
        public array $cookies,
        public IpAddress $sourceIp,
        public \DateTimeImmutable $timestamp,
        public UserIdentity $user,
        public AuthenticationState $authentication,
        public SessionState $session,
        public RequestType $requestType,
        public bool $isRest,
        public bool $isAdmin,
        public bool $isAjax,
        public bool $isCron,
        public bool $isXmlRpc,
        public bool $globalObserve = false,
    ) {
    }
}
