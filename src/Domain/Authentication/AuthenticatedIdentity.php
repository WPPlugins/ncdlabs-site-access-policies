<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Authentication;

/**
 * Authenticated identity for authorization evaluation.
 * Shared-password possession is represented without a user identity.
 */
final readonly class AuthenticatedIdentity
{
    public function __construct(
        public ?int $wordpressUserId,
        public string $source,
        public AuthenticationMethodId $method,
        public string $email = '',
        public string $emailDomain = '',
        public bool $isNamedUser = false,
        public bool $isCredentialPossessionOnly = false,
    ) {
    }

    public static function wordpressUser(int $userId, string $email = '', string $emailDomain = ''): self
    {
        return new self(
            $userId > 0 ? $userId : null,
            'wordpress',
            AuthenticationMethodId::WordpressLogin,
            $email,
            $emailDomain,
            $userId > 0,
            false,
        );
    }

    public static function credentialPossession(AuthenticationMethodId $method): self
    {
        return new self(
            null,
            'credential',
            $method,
            '',
            '',
            false,
            true,
        );
    }
}
