<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Rest\Controllers;

use WP_REST_Request;
use WP_REST_Response;
use WPAccessPolicyManager\Diagnostics\CriticalAlertService;

final class DashboardController extends AbstractRestController
{
    public function dashboard(): WP_REST_Response
    {
        return new WP_REST_Response(
            $this->container->get(\WPAccessPolicyManager\Diagnostics\DashboardService::class)->build()
        );
    }
    public function getAlert(WP_REST_Request $request): WP_REST_Response
    {
        $alert = $this->container->get(CriticalAlertService::class)->get((string) $request['id']);
        if ($alert === null) {
            return new WP_REST_Response([
                'message' => __('Alert not found or already resolved.', 'ncdlabs-site-access-policies'),
                'resolved' => true,
            ], 404);
        }

        return new WP_REST_Response($alert);
    }
    public function fixAlert(WP_REST_Request $request): WP_REST_Response
    {
        $result = $this->container->get(CriticalAlertService::class)->fix((string) $request['id']);

        return new WP_REST_Response($result, ! empty($result['ok']) ? 200 : 400);
    }
}
