<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Infrastructure\Simulation;

use WPAccessPolicyManager\Application\Session\SessionVerificationPort;
use WPAccessPolicyManager\Application\Simulation\SimulationRuntimeContext;
use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Decorates production session verification with simulation overrides.
 */
final class SimulationAwareSessionVerificationAdapter implements SessionVerificationPort
{
    public function __construct(
        private readonly SessionVerificationPort $inner,
        private readonly SimulationRuntimeContext $simulation,
    ) {
    }

    public function isValidForPolicy(RequestContext $context, int $policyId): bool
    {
        if ($this->simulation->isActive()) {
            if ($this->simulation->hasValidSessionForPolicy($policyId)) {
                return true;
            }
            if ($context->authentication->hasValidPluginSession) {
                $bound = $context->authentication->sessionPolicyId;
                if ($bound === null || $bound === $policyId || $bound === 0) {
                    return true;
                }
            }
        }

        return $this->inner->isValidForPolicy($context, $policyId);
    }
}
