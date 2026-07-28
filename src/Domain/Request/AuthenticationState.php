<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Request;

/**
 * Challenge / credential progress already known for this request.
 *
 * @param list<string> $satisfiedMethods AuthenticationMethodId values as strings
 */
final readonly class AuthenticationState
{
    /**
     * @param list<string> $satisfiedMethods
     */
    public function __construct(
        public bool $hasValidPluginSession,
        public ?int $sessionPolicyId,
        public string $sessionType,
        public array $satisfiedMethods,
        public bool $passwordChallengeOk,
        public bool $passkeyChallengeOk,
        public bool $recoveryActive,
    ) {
    }

    public static function empty(): self
    {
        return new self(false, null, '', [], false, false, false);
    }
}
