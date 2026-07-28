<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Rest\Controllers;

use WP_REST_Request;
use WP_REST_Response;
use WPAccessPolicyManager\Audit\AuditService;
use WPAccessPolicyManager\Recovery\RecoveryService;

final class AuditRecoveryController extends AbstractRestController
{
    public function audit(WP_REST_Request $request): WP_REST_Response
    {
        return new WP_REST_Response($this->container->get(AuditService::class)->search($request->get_params()));
    }
    public function auditExport(WP_REST_Request $request): WP_REST_Response
    {
        $format = (string) ($request->get_param('format') ?: 'json');
        $body = $this->container->get(AuditService::class)->export($format);

        return new WP_REST_Response(['format' => $format, 'body' => $body]);
    }
    public function listRecovery(): WP_REST_Response
    {
        return new WP_REST_Response([
            'items' => $this->container->get(RecoveryService::class)->list(),
            'readiness' => $this->container->get(RecoveryService::class)->readiness(),
        ]);
    }
    public function recoveryCodes(): WP_REST_Response
    {
        $codes = $this->container->get(RecoveryService::class)->generateRecoveryCodes();

        return new WP_REST_Response(['codes' => $codes]);
    }
    public function breakGlass(): WP_REST_Response
    {
        return new WP_REST_Response($this->container->get(RecoveryService::class)->createBreakGlass());
    }
    public function setBreakGlassStatus(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $status = (string) (($request->get_json_params() ?: [])['status'] ?? 'enabled');
            $ok = $this->container->get(RecoveryService::class)->setBreakGlassStatus((int) $request['id'], $status);
            if (! $ok) {
                return new WP_REST_Response(['message' => 'Not found'], 404);
            }
            $this->container->get(AuditService::class)->log('break_glass_status', [
                'result' => 'ok',
                'severity' => 'warning',
                'metadata' => ['id' => (int) $request['id'], 'status' => $status],
            ]);

            return new WP_REST_Response(['ok' => true, 'status' => $status]);
        } catch (\Throwable $e) {
            return new WP_REST_Response(['message' => $e->getMessage()], 400);
        }
    }
}
