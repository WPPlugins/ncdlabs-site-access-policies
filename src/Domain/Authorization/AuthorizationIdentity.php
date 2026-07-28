<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Authorization;

/**
 * Identity projection for authorization (from AuthenticationDecision + RequestContext).
 * Shared-password possession is never a named WordPress user.
 */
final readonly class AuthorizationIdentity
{
    public const TYPE_NAMED_USER = 'named_user';
    public const TYPE_CREDENTIAL_POSSESSION = 'credential_possession';
    public const TYPE_ANONYMOUS = 'anonymous';

    /**
     * @param list<string> $roles
     * @param list<string> $capabilities
     */
    public function __construct(
        public string $type,
        public ?int $wordpressUserId,
        public string $email = '',
        public string $emailDomain = '',
        public array $roles = [],
        public array $capabilities = [],
        public bool $passwordOk = false,
        public bool $passkeyOk = false,
        public string $authMethod = '',
    ) {
    }

    public function isNamedUser(): bool
    {
        return $this->type === self::TYPE_NAMED_USER && ($this->wordpressUserId ?? 0) > 0;
    }

    public function isCredentialPossessionOnly(): bool
    {
        return $this->type === self::TYPE_CREDENTIAL_POSSESSION;
    }

    public function isAnonymous(): bool
    {
        return $this->type === self::TYPE_ANONYMOUS;
    }
}
