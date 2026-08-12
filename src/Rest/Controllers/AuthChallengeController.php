<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Rest\Controllers;

use WP_REST_Request;
use WP_REST_Response;
use WPAccessPolicyManager\Auth\ChallengeAuthenticationService;

final class AuthChallengeController extends AbstractRestController
{
    public function authPassword(WP_REST_Request $request): WP_REST_Response
    {
        return $this->fromResult(
            $this->auth()->authenticatePassword($request->get_json_params() ?: [])
        );
    }

    public function authPasskeyOptions(WP_REST_Request $request): WP_REST_Response
    {
        try {
            return $this->fromResult(
                $this->auth()->passkeyOptions($request->get_json_params() ?: [])
            );
        } catch (\Throwable $e) {
            return $this->upgradeResponse($e, 'pro');
        }
    }

    public function authPasskey(WP_REST_Request $request): WP_REST_Response
    {
        try {
            return $this->fromResult(
                $this->auth()->authenticatePasskey($request->get_json_params() ?: [])
            );
        } catch (\Throwable $e) {
            return $this->upgradeResponse($e, 'pro');
        }
    }

    public function authRecovery(WP_REST_Request $request): WP_REST_Response
    {
        return $this->fromResult(
            $this->auth()->authenticateRecovery($request->get_json_params() ?: [], 'challenge')
        );
    }

    public function authEmailRequest(WP_REST_Request $request): WP_REST_Response
    {
        return $this->fromResult(
            $this->auth()->requestEmailVerification($request->get_json_params() ?: [])
        );
    }

    public function authEmailConfirm(WP_REST_Request $request): WP_REST_Response
    {
        $params = $request->get_json_params() ?: [];
        $token = (string) ($params['token'] ?? $request->get_param('token') ?? '');

        return $this->fromResult($this->auth()->confirmVerifiedEmail($token));
    }

    public function authIdpStart(WP_REST_Request $request): WP_REST_Response
    {
        $result = $this->auth()->startIdp(
            (int) $request->get_param('policy_id'),
            (string) ($request->get_param('return') ?? '')
        );
        if (! empty($result['exit']) && isset($result['redirect'])) {
            // External IdP authorize URL (not a same-site return); host allowlist belongs to the IdP client.
            // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
            wp_redirect((string) $result['redirect']);
            exit;
        }

        return $this->fromResult($result);
    }

    public function authIdpCallback(WP_REST_Request $request): WP_REST_Response
    {
        $result = $this->auth()->completeIdp(
            $request->get_params(),
            $request->get_json_params() ?: []
        );
        if (! empty($result['exit']) && isset($result['redirect'])) {
            wp_safe_redirect((string) $result['redirect']);
            exit;
        }

        return $this->fromResult($result);
    }

    private function auth(): ChallengeAuthenticationService
    {
        return $this->container->get(ChallengeAuthenticationService::class);
    }

    /**
     * @param array{status: int, body: array<string, mixed>, redirect?: string|null, exit?: bool} $result
     */
    private function fromResult(array $result): WP_REST_Response
    {
        return new WP_REST_Response($result['body'], $result['status']);
    }
}
