<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Rest\Controllers;

use WP_REST_Request;
use WP_REST_Response;
use WPAccessPolicyManager\Audit\AuditService;
use WPAccessPolicyManager\Auth\PasskeyService;

final class PasskeysController extends AbstractRestController
{
    public function listPasskeys(): WP_REST_Response
    {
        try {
            return new WP_REST_Response($this->container->get(PasskeyService::class)->list());
        } catch (\Throwable $e) {
            return $this->upgradeResponse($e, 'pro');
        }
    }

    public function passkeyRegisterOptions(): WP_REST_Response
    {
        try {
            $userId = get_current_user_id();

            return new WP_REST_Response($this->container->get(PasskeyService::class)->createRegistrationOptions($userId));
        } catch (\Throwable $e) {
            return $this->upgradeResponse($e, 'pro');
        }
    }

    public function passkeyRegister(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $params = $request->get_json_params() ?: [];
            $credential = is_array($params['credential'] ?? null) ? $params['credential'] : $params;
            if (array_key_exists('label', $params)) {
                $credential['label'] = (string) $params['label'];
            }

            $result = $this->container->get(PasskeyService::class)->completeRegistration(
                get_current_user_id(),
                $credential
            );
            $this->container->get(AuditService::class)->log('passkey_enrolled', [
                'result' => 'ok',
                'credential_id' => $result['id'] ?? null,
            ]);

            return new WP_REST_Response($result, 201);
        } catch (\Throwable $e) {
            return $this->upgradeResponse($e, 'pro');
        }
    }

    public function updatePasskeyLabel(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $params = $request->get_json_params() ?: [];
            $label = (string) ($params['label'] ?? '');
            $this->container->get(PasskeyService::class)->updateLabel((int) $request['id'], $label);
            $this->container->get(AuditService::class)->log('passkey_label_updated', [
                'result' => 'ok',
                'credential_id' => (int) $request['id'],
            ]);

            return new WP_REST_Response(['ok' => true]);
        } catch (\Throwable $e) {
            return $this->upgradeResponse($e, 'pro');
        }
    }

    public function revokePasskey(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $this->container->get(PasskeyService::class)->revoke((int) $request['id']);
            $this->container->get(AuditService::class)->log('passkey_revoked', ['result' => 'ok']);

            return new WP_REST_Response(['ok' => true]);
        } catch (\Throwable $e) {
            return $this->upgradeResponse($e, 'pro');
        }
    }
}
