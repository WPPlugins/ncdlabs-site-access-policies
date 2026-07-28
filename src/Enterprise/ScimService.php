<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Enterprise;

use WPAccessPolicyManager\Support\FeatureUnavailableException;

/**
 * Free stub — SCIM ships in Premium (Enterprise).
 */
class ScimService
{
    public function endpointInfo(): array
    {
        return ['enabled' => false, 'upgrade_url' => \WPAccessPolicyManager\Support\AddonRegistry::instance()->upgradeUrl('enterprise')];
    }

    public function rotateToken(): array
    {
        throw new FeatureUnavailableException('enterprise', 'scim');
    }

    public function authenticateBearer(string $token): bool
    {
        unset($token);

        return false;
    }

    public function handle(string $resource, string $method, array $body, ?string $id = null, array $query = []): array
    {
        unset($resource, $method, $body, $id, $query);

        return [
            'schemas' => ['urn:ietf:params:scim:api:messages:2.0:Error'],
            'detail' => 'premium_required',
            'status' => 403,
        ];
    }
}
