<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Rest\Controllers;

use WP_REST_Request;
use WP_REST_Response;
use WPAccessPolicyManager\Audit\AuditService;
use WPAccessPolicyManager\Authorization\AuthorizationService;
use WPAccessPolicyManager\Session\SessionService;

final class UsersSessionsController extends AbstractRestController
{
    public function listUsers(): WP_REST_Response
    {
        return new WP_REST_Response($this->container->get(AuthorizationService::class)->listAuthorizedUsers());
    }
    public function listSiteUsers(): WP_REST_Response
    {
        return new WP_REST_Response($this->container->get(AuthorizationService::class)->listSiteUsers());
    }
    public function listSiteRoles(): WP_REST_Response
    {
        $wpRoles = wp_roles();
        $roles = [];
        foreach ($wpRoles->roles as $slug => $role) {
            $roles[] = [
                'id' => (string) $slug,
                'label' => translate_user_role((string) ($role['name'] ?? $slug)),
            ];
        }

        return new WP_REST_Response($roles);
    }

    public function siteLoginUrl(): WP_REST_Response
    {
        $detected = \WPAccessPolicyManager\Support\LoginUrl::detect();

        return new WP_REST_Response([
            'url' => $detected['url'],
            'path' => $detected['path'],
        ]);
    }

    public function authorizeUser(WP_REST_Request $request): WP_REST_Response
    {
        $this->container->get(AuthorizationService::class)->authorizeUser((int) $request['id'], $request->get_json_params() ?: []);
        $this->container->get(AuditService::class)->log('user_authorized', ['user_id' => (int) $request['id'], 'result' => 'ok']);

        return new WP_REST_Response(['ok' => true]);
    }
    public function revokeUser(WP_REST_Request $request): WP_REST_Response
    {
        $this->container->get(AuthorizationService::class)->revokeUser((int) $request['id']);
        $this->container->get(AuditService::class)->log('user_revoked', ['user_id' => (int) $request['id'], 'result' => 'ok']);

        return new WP_REST_Response(['ok' => true]);
    }
    public function listSessions(): WP_REST_Response
    {
        return new WP_REST_Response($this->container->get(SessionService::class)->listActive());
    }
    public function revokeSession(WP_REST_Request $request): WP_REST_Response
    {
        $this->container->get(SessionService::class)->revoke((int) $request['id']);
        $this->container->get(AuditService::class)->log('session_revoked', ['result' => 'ok']);

        return new WP_REST_Response(['ok' => true]);
    }
}
