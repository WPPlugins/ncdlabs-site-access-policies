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
    public function authorizeUsers(WP_REST_Request $request): WP_REST_Response
    {
        $params = $request->get_json_params() ?: [];
        $incoming = $params['user_ids'] ?? null;
        if (! is_array($incoming) || $incoming === [] || count($incoming) > 500) {
            return new WP_REST_Response(['message' => __('Choose between 1 and 500 users.', 'ncdlabs-site-access-policies')], 400);
        }
        foreach ($incoming as $id) {
            if ((! is_int($id) && (! is_string($id) || ! ctype_digit($id))) || (int) $id < 1) {
                return new WP_REST_Response(['message' => __('The selected user list is invalid.', 'ncdlabs-site-access-policies')], 400);
            }
        }

        $userIds = array_values(array_unique(array_map('intval', $incoming)));
        $count = $this->container->get(AuthorizationService::class)->authorizeUsers($userIds);
        $this->container->get(AuditService::class)->log('users_authorized_bulk', [
            'result' => 'ok',
            'metadata' => ['user_ids' => $userIds],
        ]);

        return new WP_REST_Response(['ok' => true, 'authorized' => $count]);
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
