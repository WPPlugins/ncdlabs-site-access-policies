<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Authorization;

use WPAccessPolicyManager\Support\FeatureUnavailableException;

/**
 * Free stub — Email Domains ship in Premium (Pro).
 */
class EmailDomainService
{
    public function assertPro(): void
    {
        throw new FeatureUnavailableException('pro', 'email_domains');
    }

    public function list(): array
    {
        return [];
    }

    public function create(array $data): array
    {
        unset($data);
        $this->assertPro();

        return [];
    }

    public function domainAllowed(string $email): bool
    {
        unset($email);

        return false;
    }

    public function maybeProvision(string $email, array $verifiedClaims = []): ?\WP_User
    {
        unset($email, $verifiedClaims);
        $this->assertPro();

        return null;
    }
}
