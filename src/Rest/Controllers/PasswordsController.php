<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Rest\Controllers;

use WP_REST_Request;
use WP_REST_Response;
use WPAccessPolicyManager\Audit\AuditService;
use WPAccessPolicyManager\Auth\PasswordService;

final class PasswordsController extends AbstractRestController
{
    public function listPasswords(): WP_REST_Response
    {
        return new WP_REST_Response($this->container->get(PasswordService::class)->list());
    }
    public function createPassword(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $created = $this->container->get(PasswordService::class)->create($request->get_json_params() ?: []);
            $this->container->get(AuditService::class)->log('password_created', ['result' => 'ok']);

            return new WP_REST_Response($created, 201);
        } catch (\Throwable $e) {
            return new WP_REST_Response(['message' => $e->getMessage()], 400);
        }
    }
    public function revokePassword(WP_REST_Request $request): WP_REST_Response
    {
        $this->container->get(PasswordService::class)->revoke((int) $request['id']);
        $this->container->get(AuditService::class)->log('password_revoked', ['result' => 'ok']);

        return new WP_REST_Response(['ok' => true]);
    }
    public function rotatePassword(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $params = $request->get_json_params() ?: [];
            $this->container->get(PasswordService::class)->rotate(
                (int) $request['id'],
                (string) ($params['password'] ?? ''),
                ! isset($params['revoke_sessions']) || (bool) $params['revoke_sessions'],
                isset($params['expires_at']) ? (string) $params['expires_at'] : null
            );
            $this->container->get(AuditService::class)->log('password_rotated', ['result' => 'ok']);

            return new WP_REST_Response(['ok' => true]);
        } catch (\Throwable $e) {
            return new WP_REST_Response(['message' => $e->getMessage()], 400);
        }
    }
    public function passwordExpiration(WP_REST_Request $request): WP_REST_Response
    {
        $params = $request->get_json_params() ?: [];
        $expires = array_key_exists('expires_at', $params) ? (string) ($params['expires_at'] ?? '') : '';
        $this->container->get(PasswordService::class)->setExpiration(
            (int) $request['id'],
            $expires !== '' ? $expires : null
        );

        return new WP_REST_Response(['ok' => true]);
    }
    public function assignPassword(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $params = $request->get_json_params() ?: [];
            $policyIds = is_array($params['policy_ids'] ?? null) ? $params['policy_ids'] : [];
            $this->container->get(PasswordService::class)->assignToPolicies(
                (int) $request['id'],
                array_map('intval', $policyIds)
            );
            $this->container->get(AuditService::class)->log('password_assigned', [
                'credential_id' => (int) $request['id'],
                'result' => 'ok',
            ]);

            return new WP_REST_Response($this->container->get(PasswordService::class)->find((int) $request['id']));
        } catch (\Throwable $e) {
            return new WP_REST_Response(['message' => $e->getMessage()], 400);
        }
    }
}
