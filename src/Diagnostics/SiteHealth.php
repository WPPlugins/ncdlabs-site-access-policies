<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Diagnostics;

use WPAccessPolicyManager\Container;

final class SiteHealth
{
    public function __construct(private readonly Container $container)
    {
    }

    public function registerTests(array $tests): array
    {
        $tests['direct']['wpapm_passkey'] = [
            'label' => __('ncdLabs Site Access Policies — Passkey readiness', 'ncdlabs-site-access-policies'),
            'test' => [$this, 'testPasskey'],
        ];
        $tests['direct']['wpapm_recovery'] = [
            'label' => __('ncdLabs Site Access Policies — Recovery readiness', 'ncdlabs-site-access-policies'),
            'test' => [$this, 'testRecovery'],
        ];

        return $tests;
    }

    public function testPasskey(): array
    {
        /** @var \WPAccessPolicyManager\Auth\PasskeyService $passkeys */
        $passkeys = $this->container->get(\WPAccessPolicyManager\Auth\PasskeyService::class);
        $ok = $passkeys->isAvailable();

        return [
            'label' => __('Passkey readiness', 'ncdlabs-site-access-policies'),
            'status' => $ok ? 'good' : 'recommended',
            'badge' => [
                'label' => 'WPAPM',
                'color' => $ok ? 'blue' : 'orange',
            ],
            'description' => $ok
                ? '<p>' . esc_html__('HTTPS is available for WebAuthn.', 'ncdlabs-site-access-policies') . '</p>'
                : '<p>' . esc_html__('Passkeys require HTTPS (or a local development environment).', 'ncdlabs-site-access-policies') . '</p>',
            'test' => 'wpapm_passkey',
        ];
    }

    public function testRecovery(): array
    {
        /** @var \WPAccessPolicyManager\Recovery\RecoveryService $recovery */
        $recovery = $this->container->get(\WPAccessPolicyManager\Recovery\RecoveryService::class);
        $ready = $recovery->readiness()['ready'];

        return [
            'label' => __('Recovery readiness', 'ncdlabs-site-access-policies'),
            'status' => $ready ? 'good' : 'recommended',
            'badge' => [
                'label' => 'WPAPM',
                'color' => $ready ? 'blue' : 'orange',
            ],
            'description' => $ready
                ? '<p>' . esc_html__('Recovery path configured.', 'ncdlabs-site-access-policies') . '</p>'
                : '<p>' . esc_html__('Generate recovery codes before enabling passkey-only policies.', 'ncdlabs-site-access-policies') . '</p>',
            'test' => 'wpapm_recovery',
        ];
    }
}
