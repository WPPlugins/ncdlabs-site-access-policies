<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Infrastructure\Simulation;

use WPAccessPolicyManager\Application\Simulation\SimulationScenarioRepository;
use WPAccessPolicyManager\Domain\Simulation\SimulationRequest;
use WPAccessPolicyManager\Domain\Simulation\SimulationScenario;

/**
 * Options-backed scenario store (`wpapm_simulator_scenarios`). No evaluation side effects.
 */
final class OptionsSimulationScenarioRepository implements SimulationScenarioRepository
{
    private const OPTION = 'wpapm_simulator_scenarios';

    private const MAX = 50;

    /**
     * @return list<SimulationScenario>
     */
    public function all(): array
    {
        $raw = get_option(self::OPTION, []);
        if (! is_array($raw)) {
            return [];
        }

        // Scenarios can contain test emails and IP addresses. Keep them only as
        // long as the site's configured audit retention window.
        $retentionDays = max(1, (int) get_option('wpapm_audit_retention_days', 30));
        $cutoff = time() - ($retentionDays * DAY_IN_SECONDS);
        $out = [];
        $kept = [];
        foreach ($raw as $row) {
            if (! is_array($row) || ($row['id'] ?? '') === '') {
                continue;
            }
            $updated = strtotime((string) ($row['updated_at'] ?? $row['created_at'] ?? ''));
            if ($updated === false || $updated < $cutoff) {
                continue;
            }
            $kept[] = $row;
            $out[] = SimulationScenario::fromArray($row);
        }
        if (count($kept) !== count($raw)) {
            $this->persist($out);
        }

        return $out;
    }

    public function find(string $id): ?SimulationScenario
    {
        foreach ($this->all() as $scenario) {
            if ($scenario->id === $id) {
                return $scenario;
            }
        }

        return null;
    }

    public function save(SimulationScenario $scenario): SimulationScenario
    {
        $all = $this->all();
        $found = false;
        foreach ($all as $i => $existing) {
            if ($existing->id === $scenario->id) {
                $all[$i] = $scenario;
                $found = true;
                break;
            }
        }
        if (! $found) {
            array_unshift($all, $scenario);
        }
        if (count($all) > self::MAX) {
            $all = array_slice($all, 0, self::MAX);
        }
        $this->persist($all);

        return $scenario;
    }

    public function delete(string $id): bool
    {
        $all = $this->all();
        $next = array_values(array_filter($all, static fn (SimulationScenario $s): bool => $s->id !== $id));
        if (count($next) === count($all)) {
            return false;
        }
        $this->persist($next);

        return true;
    }

    public function create(string $name, SimulationRequest $request): SimulationScenario
    {
        $now = gmdate('c');
        $scenario = new SimulationScenario(
            'sim_' . bin2hex(random_bytes(8)),
            $name !== '' ? $name : __('Untitled scenario', 'ncdlabs-site-access-policies'),
            $request,
            $now,
            $now,
        );

        return $this->save($scenario);
    }

    /**
     * @param list<SimulationScenario> $scenarios
     */
    private function persist(array $scenarios): void
    {
        $payload = array_map(static fn (SimulationScenario $s): array => $s->toArray(), $scenarios);
        update_option(self::OPTION, $payload, false);
    }
}
