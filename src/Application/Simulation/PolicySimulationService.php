<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Simulation;

use WPAccessPolicyManager\Domain\Decision\AccessDecision;
use WPAccessPolicyManager\Domain\Request\RequestContext;
use WPAccessPolicyManager\Domain\Simulation\SimulationReport;
use WPAccessPolicyManager\Domain\Simulation\SimulationRequest;

/**
 * Simulation entry — production DecisionEngine only (no alternate evaluators).
 */
interface PolicySimulationService
{
    public function simulate(RequestContext $context): AccessDecision;

    public function run(SimulationRequest $request): SimulationReport;

    /**
     * @param array<string, mixed> $input
     */
    public function runFromArray(array $input): SimulationReport;
}
