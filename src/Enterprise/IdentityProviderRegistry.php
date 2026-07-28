<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Enterprise;

use WPAccessPolicyManager\Support\FeatureUnavailableException;
use WPAccessPolicyManager\Support\SafeRedirect;

/**
 * Free stub — IdP registry ships in Premium (Enterprise).
 */
class IdentityProviderRegistry
{
    public function __construct(
        protected readonly ?OidcClient $oidc = null,
        protected readonly ?SamlClient $saml = null,
        protected readonly ?SafeRedirect $redirects = null,
    ) {
    }

    public function providers(): array
    {
        return [];
    }

    public function saveProvider(string $id, array $config): void
    {
        unset($id, $config);
        throw new FeatureUnavailableException('enterprise', 'identity_providers');
    }

    public function startLogin(int $policyId, string $returnUrl): string
    {
        unset($policyId, $returnUrl);
        throw new FeatureUnavailableException('enterprise', 'identity_providers');
    }

    public function handleCallback(array $query, array $body): array
    {
        unset($query, $body);
        throw new FeatureUnavailableException('enterprise', 'identity_providers');
    }
}
