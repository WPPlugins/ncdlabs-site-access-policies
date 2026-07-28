<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Rest\Controllers;

use WP_REST_Request;
use WP_REST_Response;
use WPAccessPolicyManager\Diagnostics\DiagnosticsService;
use WPAccessPolicyManager\Support\StagingHostDetector;

final class DiagnosticsController extends AbstractRestController
{
    public function diagnostics(): WP_REST_Response
    {
        return new WP_REST_Response($this->container->get(DiagnosticsService::class)->run());
    }
    public function resolvePepper(WP_REST_Request $request): WP_REST_Response
    {
        $params = $request->get_json_params() ?: [];
        $params['guidance_enabled'] = (bool) get_option('wpapm_pepper_guidance', true);
        $service = new \WPAccessPolicyManager\Application\Pepper\PepperContextService();
        $guidance = $service->resolve(
            \WPAccessPolicyManager\Application\Pepper\PepperContext::fromArray($params)
        );

        return new WP_REST_Response([
            'guidance' => $guidance?->toArray(),
        ]);
    }
    public function listTraces(): WP_REST_Response
    {
        /** @var \WPAccessPolicyManager\Application\Trace\EvaluationTraceDiagnosticsApi $api */
        $api = $this->container->get(\WPAccessPolicyManager\Application\Trace\EvaluationTraceDiagnosticsApi::class);

        return new WP_REST_Response([
            'live_tracing' => $api->isLiveTracingEnabled(),
            'recent' => $api->recent(20),
        ]);
    }
    public function setLiveTracing(WP_REST_Request $request): WP_REST_Response
    {
        $params = $request->get_json_params() ?: [];
        $enabled = ! empty($params['enabled']);
        /** @var \WPAccessPolicyManager\Application\Trace\EvaluationTraceDiagnosticsApi $api */
        $api = $this->container->get(\WPAccessPolicyManager\Application\Trace\EvaluationTraceDiagnosticsApi::class);
        $api->enableLiveTracing($enabled);

        return new WP_REST_Response(['live_tracing' => $api->isLiveTracingEnabled()]);
    }
    public function getTrace(WP_REST_Request $request): WP_REST_Response
    {
        /** @var \WPAccessPolicyManager\Application\Trace\EvaluationTraceDiagnosticsApi $api */
        $api = $this->container->get(\WPAccessPolicyManager\Application\Trace\EvaluationTraceDiagnosticsApi::class);
        $trace = $api->retrieve((string) $request['id']);
        if ($trace === null) {
            return new WP_REST_Response(['error' => 'not_found'], 404);
        }

        return new WP_REST_Response([
            'trace' => $trace->toArray(),
            'summary' => $api->summarize($trace)->toArray(),
            'explanation' => $api->explain($trace),
        ]);
    }
    public function exportTrace(WP_REST_Request $request): WP_REST_Response
    {
        /** @var \WPAccessPolicyManager\Application\Trace\EvaluationTraceDiagnosticsApi $api */
        $api = $this->container->get(\WPAccessPolicyManager\Application\Trace\EvaluationTraceDiagnosticsApi::class);
        $export = $api->export((string) $request['id']);
        if ($export === null) {
            return new WP_REST_Response(['error' => 'not_found'], 404);
        }

        return new WP_REST_Response($export);
    }
    public function explainTrace(WP_REST_Request $request): WP_REST_Response
    {
        /** @var \WPAccessPolicyManager\Application\Trace\EvaluationTraceDiagnosticsApi $api */
        $api = $this->container->get(\WPAccessPolicyManager\Application\Trace\EvaluationTraceDiagnosticsApi::class);
        $trace = $api->retrieve((string) $request['id']);
        if ($trace === null) {
            return new WP_REST_Response(['error' => 'not_found'], 404);
        }

        return new WP_REST_Response([
            'id' => $trace->id,
            'explanation' => $api->explain($trace),
            'summary' => $api->summarize($trace)->toArray(),
            'pepper' => (new \WPAccessPolicyManager\Application\Trace\TracePepperPresenter())->pepperForOutcome($trace->outcome),
        ]);
    }
    public function stagingRecommendations(): WP_REST_Response
    {
        return new WP_REST_Response([
            'recommendations' => $this->container->get(StagingHostDetector::class)->recommendations(),
        ]);
    }
}
