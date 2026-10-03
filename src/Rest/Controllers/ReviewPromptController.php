<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Rest\Controllers;

use WPAccessPolicyManager\Application\Feedback\ReviewPromptService;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST endpoints for the in-app WordPress.org review prompt.
 */
final class ReviewPromptController extends AbstractRestController
{
    public function get(): WP_REST_Response
    {
        /** @var ReviewPromptService $service */
        $service = $this->container->get(ReviewPromptService::class);

        return new WP_REST_Response($service->payload(), 200);
    }

    public function update(WP_REST_Request $request): WP_REST_Response
    {
        $action = sanitize_key((string) ($request->get_param('action') ?? ''));

        /** @var ReviewPromptService $service */
        $service = $this->container->get(ReviewPromptService::class);

        if ($action === 'snooze') {
            $service->snooze();
        } elseif ($action === 'dismiss') {
            $service->dismissForever();
        } else {
            return $this->badRequest(__('Invalid review prompt action.', 'ncdlabs-site-access-policies'));
        }

        return new WP_REST_Response($service->payload(), 200);
    }
}
