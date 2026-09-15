<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Rest\Controllers;

use WP_REST_Request;
use WP_REST_Response;
use WPAccessPolicyManager\Setup\SetupWizardService;
use WPAccessPolicyManager\Support\NcdLabsAdminMenu;

final class SetupController extends AbstractRestController
{
    public function setupModes(): WP_REST_Response
    {
        $catalog = $this->container->get(SetupWizardService::class)->catalog();

        return new WP_REST_Response(array_merge($catalog, [
            'setup_mode' => (string) get_option('wpapm_setup_mode', ''),
            'onboarding' => (bool) get_option('wpapm_onboarding', false),
            'ncdlabs_admin_menu' => NcdLabsAdminMenu::adminConfig(),
        ]));
    }
    public function setupPreview(WP_REST_Request $request): WP_REST_Response
    {
        try {
            return new WP_REST_Response(
                $this->container->get(SetupWizardService::class)->preview($request->get_json_params() ?: [])
            );
        } catch (\Throwable $e) {
            return $this->fromThrowable($e);
        }
    }
    public function setupApply(WP_REST_Request $request): WP_REST_Response
    {
        try {
            return new WP_REST_Response(
                $this->container->get(SetupWizardService::class)->apply($request->get_json_params() ?: [])
            );
        } catch (\Throwable $e) {
            return $this->fromThrowable($e);
        }
    }
    public function setupSkip(): WP_REST_Response
    {
        return new WP_REST_Response($this->container->get(SetupWizardService::class)->skip());
    }
}
