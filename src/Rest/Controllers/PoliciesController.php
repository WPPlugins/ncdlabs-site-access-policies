<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Rest\Controllers;

use WP_REST_Request;
use WP_REST_Response;
use WPAccessPolicyManager\Application\Feedback\ReviewPromptService;
use WPAccessPolicyManager\Application\Policy\PolicyReenableService;
use WPAccessPolicyManager\Audit\AuditService;
use WPAccessPolicyManager\Domain\Policy\TimedDeactivation;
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

        return $policy ? new WP_REST_Response($policy) : $this->notFound();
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
        $this->container->get(ReviewPromptService::class)->markSuccess();

        return new WP_REST_Response($policy, 201);
    }
    public function updatePolicy(WP_REST_Request $request): WP_REST_Response
    {
        $existing = $this->container->get(PolicyRepository::class)->find((int) $request['id']);
        if (! $existing) {
            return $this->notFound();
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

        $reenable = $this->container->get(PolicyReenableService::class);
        $hasStatus = array_key_exists('status', $data);
        $nextStatus = array_key_exists('status', $data)
            ? (string) $data['status']
            : '';
        $previousStatus = (string) ($existing['status'] ?? 'enabled');

        if ($hasStatus && $nextStatus === 'disabled') {
            $minutes = array_key_exists('disable_minutes', $data)
                ? TimedDeactivation::normalizeMinutes($data['disable_minutes'])
                : 0;
            $policy = $reenable->disableWithTimer((int) $request['id'], $minutes, $previousStatus);
            if (! $policy) {
                return $this->notFound();
            }
            $this->container->get(AuditService::class)->log('policy_modified', ['policy_id' => $policy['id'], 'result' => 'ok']);

            return new WP_REST_Response($policy);
        }

        if ($hasStatus && ($nextStatus === 'enabled' || $nextStatus === 'observe-only')) {
            // Manual enable clears any pending timed deactivation, then applies remaining fields.
            $policy = $reenable->enable((int) $request['id'], $nextStatus);
            if (! $policy) {
                return $this->notFound();
            }
            $policy = $this->container->get(PolicyRepository::class)->update((int) $request['id'], $data);
            if (! $policy) {
                return $this->notFound();
            }
            $this->container->get(AuditService::class)->log('policy_modified', ['policy_id' => $policy['id'], 'result' => 'ok']);

            return new WP_REST_Response($policy);
        }

        $policy = $this->container->get(PolicyRepository::class)->update((int) $request['id'], $data);
        if (! $policy) {
            return $this->notFound();
        }
        $this->container->get(AuditService::class)->log('policy_modified', ['policy_id' => $policy['id'], 'result' => 'ok']);

        return new WP_REST_Response($policy);
    }
    public function deletePolicy(WP_REST_Request $request): WP_REST_Response
    {
        $id = (int) $request['id'];
        $repo = $this->container->get(PolicyRepository::class);
        $policy = $repo->find($id);
        if (! $policy) {
            return $this->notFound();
        }
        if (! empty($policy['is_default'])) {
            return $this->badRequest(__('The default policy cannot be deleted.', 'ncdlabs-site-access-policies'));
        }
        if (in_array((string) ($policy['status'] ?? ''), ['enabled', 'observe-only'], true)) {
            return $this->badRequest(__('Disable this policy before deleting it.', 'ncdlabs-site-access-policies'));
        }

        $ok = $repo->delete($id);
        if ($ok) {
            $this->container->get(AuditService::class)->log('policy_deleted', ['policy_id' => $id, 'result' => 'ok']);
        }

        return $ok
            ? new WP_REST_Response(['deleted' => true])
            : $this->badRequest(__('Could not delete the policy.', 'ncdlabs-site-access-policies'));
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
