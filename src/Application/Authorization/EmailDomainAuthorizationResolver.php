<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Authorization;

interface EmailDomainAuthorizationResolver
{
    public function domainAllowed(string $email): bool;
}
