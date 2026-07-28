<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Authentication;

/**
 * Capabilities metadata for challenge selection and diagnostics.
 */
final readonly class AuthenticationMethodCapabilities
{
    public function __construct(
        public bool $supportsChallenge = true,
        public bool $supportsExistingSession = true,
        public bool $supportsUserIdentity = false,
        public bool $supportsPasswordless = false,
        public bool $requiresHttps = false,
        public bool $requiresBrowserInteraction = false,
    ) {
    }
}
