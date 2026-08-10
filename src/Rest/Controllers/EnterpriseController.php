<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Rest\Controllers;

use WP_REST_Request;
use WP_REST_Response;
use WPAccessPolicyManager\Enterprise\ComplianceService;
use WPAccessPolicyManager\Enterprise\IdentityProviderRegistry;
use WPAccessPolicyManager\Enterprise\ScimService;
use WPAccessPolicyManager\Support\AddonRegistry;

final class EnterpriseController extends AbstractRestController
{
    public function idp(): WP_REST_Response
    {
        if (! AddonRegistry::instance()->has('identity_providers')) {
            return new WP_REST_Response([
                'providers' => [],
                'upgrade_url' => AddonRegistry::instance()->upgradeUrl('enterprise'),
            ]);
        }

        return new WP_REST_Response($this->container->get(IdentityProviderRegistry::class)->providers());
    }
    public function saveIdp(WP_REST_Request $request): WP_REST_Response
    {
        try {
            AddonRegistry::instance()->require('identity_providers', 'enterprise');
            $params = $request->get_json_params() ?: [];
            $id = (string) ($params['id'] ?? '');
            $config = is_array($params['config'] ?? null) ? $params['config'] : $params;
            unset($config['id']);
            $this->container->get(IdentityProviderRegistry::class)->saveProvider($id, $config);

            return new WP_REST_Response($this->container->get(IdentityProviderRegistry::class)->providers());
        } catch (\Throwable $e) {
            return $this->upgradeResponse($e, 'enterprise');
        }
    }
    public function compliance(): WP_REST_Response
    {
        try {
            AddonRegistry::instance()->require('compliance', 'enterprise');

            return new WP_REST_Response($this->container->get(ComplianceService::class)->evidencePackage());
        } catch (\Throwable $e) {
            return $this->upgradeResponse($e, 'enterprise');
        }
    }
    public function scim(): WP_REST_Response
    {
        if (! AddonRegistry::instance()->has('scim')) {
            return new WP_REST_Response([
                'enabled' => false,
                'upgrade_url' => AddonRegistry::instance()->upgradeUrl('enterprise'),
            ]);
        }

        return new WP_REST_Response($this->container->get(ScimService::class)->endpointInfo());
    }
    public function scimToken(WP_REST_Request $request): WP_REST_Response
    {
        try {
            AddonRegistry::instance()->require('scim', 'enterprise');

            return new WP_REST_Response($this->container->get(ScimService::class)->rotateToken(), 201);
        } catch (\Throwable $e) {
            return $this->upgradeResponse($e, 'enterprise');
        }
    }
    public function siem(): WP_REST_Response
    {
        if (! AddonRegistry::instance()->has('siem')) {
            return new WP_REST_Response([
                'endpoints' => [],
                'enabled' => false,
                'upgrade_url' => AddonRegistry::instance()->upgradeUrl('enterprise'),
            ]);
        }

        $stored = get_option('wpapm_siem_endpoints', []);

        return new WP_REST_Response([
            'endpoints' => is_array($stored) ? $stored : [],
            'enabled' => true,
        ]);
    }
    public function saveSiem(WP_REST_Request $request): WP_REST_Response
    {
        try {
            AddonRegistry::instance()->require('siem', 'enterprise');
            $params = $request->get_json_params() ?: [];
            $endpoints = $params['endpoints'] ?? [];

            return new WP_REST_Response([
                'endpoints' => $this->container->get(\WPAccessPolicyManager\Enterprise\SiemService::class)->saveEndpoints(
                    is_array($endpoints) ? $endpoints : []
                ),
                'enabled' => true,
            ]);
        } catch (\Throwable $e) {
            return $this->upgradeResponse($e, 'enterprise');
        }
    }
    public function scimPermission(): bool
    {
        return $this->container->get(ScimService::class)->authenticateBearer(
            $this->bearerToken()
        );
    }
    public function scimHandle(WP_REST_Request $request): WP_REST_Response
    {
        $resource = (string) $request['resource'];
        $id = isset($request['id']) ? (string) $request['id'] : null;
        $result = $this->container->get(ScimService::class)->handle(
            $resource,
            $request->get_method(),
            $request->get_json_params() ?: [],
            $id,
            $request->get_params()
        );
        $status = (int) ($result['status'] ?? 200);
        unset($result['status']);

        return new WP_REST_Response($result, $status);
    }
}
