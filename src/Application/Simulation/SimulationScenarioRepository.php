<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Simulation;

use WPAccessPolicyManager\Domain\Simulation\SimulationScenario;

interface SimulationScenarioRepository
{
    /**
     * @return list<SimulationScenario>
     */
    public function all(): array;

    public function find(string $id): ?SimulationScenario;

    public function save(SimulationScenario $scenario): SimulationScenario;

    public function delete(string $id): bool;

    public function create(string $name, \WPAccessPolicyManager\Domain\Simulation\SimulationRequest $request): SimulationScenario;
}
