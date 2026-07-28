<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Rest\Controllers;

use WPAccessPolicyManager\Container;
use WPAccessPolicyManager\Support\AddonRegistry;
use WPAccessPolicyManager\Support\FeatureUnavailableException;
use WPAccessPolicyManager\Support\RequestVars;
use WP_REST_Response;

abstract class AbstractRestController
{
    public function __construct(protected readonly Container $container)
    {
    }

    protected function bearerToken(): string
    {
        $header = (string) RequestVars::authorizationHeader();
        if (preg_match('/Bearer\s+(\S+)/i', $header, $m)) {
            return $m[1];
        }

        return '';
    }

    protected function upgradeResponse(\Throwable $e, string $fallbackTier = 'pro'): WP_REST_Response
    {
        if ($e instanceof FeatureUnavailableException) {
            return new WP_REST_Response($e->toRestData(), 402);
        }

        return new WP_REST_Response([
            'message' => $e->getMessage(),
            'upgrade' => $fallbackTier,
            'upgrade_url' => AddonRegistry::instance()->upgradeUrl($fallbackTier),
        ], 402);
    }
}
