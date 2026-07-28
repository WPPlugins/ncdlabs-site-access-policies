<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Rest\Controllers;

use WP_REST_Request;
use WP_REST_Response;
use WPAccessPolicyManager\Audit\AuditService;
use WPAccessPolicyManager\Policy\PolicyAnalyzer;
use WPAccessPolicyManager\Policy\PolicyRepository;
use WPAccessPolicyManager\Policy\PolicySimulator;
use WPAccessPolicyManager\Policy\PolicyValidator;
use WPAccessPolicyManager\Policy\ScopeMatcher;

final class PoliciesController extends AbstractRestController
{
    public function listPolicies(): WP_REST_Response
    {
        return new WP_REST_Response($this->container->get(PolicyRepository::class)->all());
    }
    public function getPolicy(WP_REST_Request $request): WP_REST_Response
    {
        $policy = $this->container->get(PolicyRepository::class)->find((int) $request['id']);

        return $policy ? new WP_REST_Response($policy) : new WP_REST_Response(['message' => 'Not found'], 404);
    }
    public function createPolicy(WP_REST_Request $request): WP_REST_Response
    {
        $data = $request->get_json_params() ?: [];
        $errors = $this->container->get(PolicyValidator::class)->validate($data);
        if ($errors) {
            return new WP_REST_Response(['message' => implode(' ', $errors)], 400);
        }

        $policy = $this->container->get(PolicyRepository::class)->create($data);
        $this->container->get(AuditService::class)->log('policy_created', ['policy_id' => $policy['id'] ?? null, 'result' => 'ok']);

        return new WP_REST_Response($policy, 201);
    }
    public function updatePolicy(WP_REST_Request $request): WP_REST_Response
    {
        $existing = $this->container->get(PolicyRepository::class)->find((int) $request['id']);
        if (! $existing) {
            return new WP_REST_Response(['message' => 'Not found'], 404);
        }

        $data = $request->get_json_params() ?: [];
        $merged = array_merge($existing, $data);
        $errors = $this->container->get(PolicyValidator::class)->validate(
            $merged,
            ! empty($existing['is_default'])
        );
        if ($errors) {
            return new WP_REST_Response(['message' => implode(' ', $errors)], 400);
        }

        $policy = $this->container->get(PolicyRepository::class)->update((int) $request['id'], $data);
        if (! $policy) {
            return new WP_REST_Response(['message' => 'Not found'], 404);
        }
        $this->container->get(AuditService::class)->log('policy_modified', ['policy_id' => $policy['id'], 'result' => 'ok']);

        return new WP_REST_Response($policy);
    }
    public function deletePolicy(WP_REST_Request $request): WP_REST_Response
    {
        $ok = $this->container->get(PolicyRepository::class)->delete((int) $request['id']);
        if ($ok) {
            $this->container->get(AuditService::class)->log('policy_deleted', ['policy_id' => (int) $request['id'], 'result' => 'ok']);
        }

        return new WP_REST_Response(['deleted' => $ok], $ok ? 200 : 400);
    }
    public function reorderPolicies(WP_REST_Request $request): WP_REST_Response
    {
        $ids = $request->get_json_params()['ids'] ?? [];
        $this->container->get(PolicyRepository::class)->reorder(array_map('intval', (array) $ids));
        $this->container->get(AuditService::class)->log('policy_reordered', ['result' => 'ok']);

        return new WP_REST_Response(['ok' => true]);
    }
    public function policyRevisions(WP_REST_Request $request): WP_REST_Response
    {
        return new WP_REST_Response($this->container->get(PolicyRepository::class)->revisions((int) $request['id']));
    }
    public function simulate(WP_REST_Request $request): WP_REST_Response
    {
        return new WP_REST_Response($this->container->get(PolicySimulator::class)->simulate($request->get_json_params() ?: []));
    }
    public function analyze(): WP_REST_Response
    {
        return new WP_REST_Response($this->container->get(PolicyAnalyzer::class)->analyze());
    }
    public function validateScope(WP_REST_Request $request): WP_REST_Response
    {
        $params = $request->get_json_params() ?: [];
        $matcher = $this->container->get(ScopeMatcher::class);
        $type = (string) ($params['scope_type'] ?? '');
        $value = (string) ($params['scope_value'] ?? '');

        return new WP_REST_Response([
            'errors' => $matcher->validate($type, $value),
            'examples' => $matcher->examples($type, $value),
        ]);
    }
}
