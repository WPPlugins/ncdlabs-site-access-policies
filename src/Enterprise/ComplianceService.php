<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Enterprise;

use WPAccessPolicyManager\Auth\PasskeyService;
use WPAccessPolicyManager\Policy\PolicyRepository;
use WPAccessPolicyManager\Session\SessionService;
use WPAccessPolicyManager\Support\FeatureUnavailableException;

/**
 * Free stub — compliance evidence ships in Premium (Enterprise).
 */
class ComplianceService
{
    public function __construct(
        protected readonly ?PolicyRepository $policies = null,
        protected readonly ?PasskeyService $passkeys = null,
        protected readonly ?SessionService $sessions = null,
    ) {
    }

    public function evidencePackage(): array
    {
        throw new FeatureUnavailableException('enterprise', 'compliance');
    }
}
