<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Pepper;

/**
 * Immutable inputs for PePperContextService (deterministic).
 */
final readonly class PepperContext
{
    /**
     * @param array<string, mixed> $diagnostics Safe-only flags; never secrets.
     */
    public function __construct(
        public string $page,
        public string $action = '',
        public bool $onboarding = false,
        public bool $hasCustomPolicies = true,
        public string $edition = 'free',
        public bool $premiumRequired = false,
        public bool $validationError = false,
        public bool $saveSuccess = false,
        public ?string $outcome = null,
        public string $diagnosticsTone = '',
        public bool $liveTracing = false,
        public bool $busy = false,
        public bool $guidanceEnabled = true,
        public array $diagnostics = [],
    ) {
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function fromArray(array $input): self
    {
        return new self(
            (string) ($input['page'] ?? ''),
            (string) ($input['action'] ?? ''),
            ! empty($input['onboarding']),
            array_key_exists('has_custom_policies', $input) ? (bool) $input['has_custom_policies'] : true,
            (string) ($input['edition'] ?? 'free'),
            ! empty($input['premium_required']) || ! empty($input['feature_locked']),
            ! empty($input['validation_error']),
            ! empty($input['save_success']),
            isset($input['outcome']) ? (string) $input['outcome'] : null,
            (string) ($input['diagnostics_tone'] ?? ''),
            ! empty($input['live_tracing']),
            ! empty($input['busy']),
            ! array_key_exists('guidance_enabled', $input) || (bool) $input['guidance_enabled'],
            is_array($input['diagnostics'] ?? null) ? $input['diagnostics'] : [],
        );
    }
}
