<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Rest\Controllers;

use WP_REST_Request;
use WP_REST_Response;
use WPAccessPolicyManager\Authorization\AccessGroupService;
use WPAccessPolicyManager\Authorization\EmailDomainService;

final class AccessGroupsController extends AbstractRestController
{
    public function listGroups(): WP_REST_Response
    {
        try {
            return new WP_REST_Response($this->container->get(AccessGroupService::class)->list());
        } catch (\Throwable $e) {
            return $this->upgradeResponse($e, 'pro');
        }
    }
    public function createGroup(WP_REST_Request $request): WP_REST_Response
    {
        try {
            return new WP_REST_Response($this->container->get(AccessGroupService::class)->create($request->get_json_params() ?: []), 201);
        } catch (\Throwable $e) {
            return $this->upgradeResponse($e, 'pro');
        }
    }
    public function updateGroup(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $group = $this->container->get(AccessGroupService::class)->update((int) $request['id'], $request->get_json_params() ?: []);

            return $group ? new WP_REST_Response($group) : new WP_REST_Response(['message' => 'Not found'], 404);
        } catch (\Throwable $e) {
            return $this->upgradeResponse($e, 'pro');
        }
    }
    public function deleteGroup(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $this->container->get(AccessGroupService::class)->delete((int) $request['id']);

            return new WP_REST_Response(['deleted' => true]);
        } catch (\Throwable $e) {
            return $this->upgradeResponse($e, 'pro');
        }
    }
    public function listDomains(): WP_REST_Response
    {
        return new WP_REST_Response($this->container->get(EmailDomainService::class)->list());
    }
    public function createDomain(WP_REST_Request $request): WP_REST_Response
    {
        try {
            return new WP_REST_Response($this->container->get(EmailDomainService::class)->create($request->get_json_params() ?: []), 201);
        } catch (\Throwable $e) {
            return $this->upgradeResponse($e, 'pro');
        }
    }
}
