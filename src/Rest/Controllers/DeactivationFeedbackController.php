<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Rest\Controllers;

use WPAccessPolicyManager\Application\Feedback\DeactivationFeedbackService;
use WP_REST_Request;
use WP_REST_Response;

final class DeactivationFeedbackController extends AbstractRestController
{
    public function submit(WP_REST_Request $request): WP_REST_Response
    {
        /** @var DeactivationFeedbackService $service */
        $service = $this->container->get(DeactivationFeedbackService::class);

        $reason = (string) $request->get_param('reason');
        $details = (string) $request->get_param('details');
        $includeDiagnostics = (bool) $request->get_param('include_diagnostics');

        $result = $service->submit($reason, $details, $includeDiagnostics);

        $status = match ($result['code']) {
            'invalid_reason' => 400,
            'rate_limited' => 429,
            default => 200,
        };

        return new WP_REST_Response([
            'sent' => $result['sent'],
            'skipped' => $result['skipped'],
            'code' => $result['code'],
            'message' => $result['message'],
        ], $status);
    }

    public function permission(): bool
    {
        return current_user_can('activate_plugins');
    }
}
