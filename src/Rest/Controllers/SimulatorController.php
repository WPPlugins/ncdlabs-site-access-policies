<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Rest\Controllers;

use WP_REST_Request;
use WP_REST_Response;

final class SimulatorController extends AbstractRestController
{
    public function listSimulatorScenarios(): WP_REST_Response
    {
        /** @var \WPAccessPolicyManager\Application\Simulation\SimulationScenarioRepository $repo */
        $repo = $this->container->get(\WPAccessPolicyManager\Application\Simulation\SimulationScenarioRepository::class);
        $rows = array_map(
            static fn ($s) => $s->toArray(),
            $repo->all()
        );

        return new WP_REST_Response(['scenarios' => $rows]);
    }
    public function saveSimulatorScenario(WP_REST_Request $request): WP_REST_Response
    {
        $params = $request->get_json_params() ?: [];
        /** @var \WPAccessPolicyManager\Infrastructure\Simulation\OptionsSimulationScenarioRepository $repo */
        $repo = $this->container->get(\WPAccessPolicyManager\Infrastructure\Simulation\OptionsSimulationScenarioRepository::class);
        $req = \WPAccessPolicyManager\Domain\Simulation\SimulationRequest::fromArray(
            is_array($params['request'] ?? null) ? $params['request'] : $params
        );
        $id = (string) ($params['id'] ?? '');
        $name = (string) ($params['name'] ?? __('Untitled scenario', 'ncdlabs-site-access-policies'));
        $now = gmdate('c');
        if ($id !== '') {
            $existing = $repo->find($id);
            $scenario = new \WPAccessPolicyManager\Domain\Simulation\SimulationScenario(
                $id,
                $name,
                $req,
                $existing?->createdAt ?: $now,
                $now,
                is_array($params['last_report'] ?? null) ? $params['last_report'] : ($existing !== null ? $existing->lastReport : []),
            );
            $saved = $repo->save($scenario);
        } else {
            $saved = $repo->create($name, $req);
            if (is_array($params['last_report'] ?? null)) {
                $saved = $repo->save(new \WPAccessPolicyManager\Domain\Simulation\SimulationScenario(
                    $saved->id,
                    $saved->name,
                    $saved->request,
                    $saved->createdAt,
                    gmdate('c'),
                    $params['last_report'],
                ));
            }
        }

        return new WP_REST_Response($saved->toArray());
    }
    public function deleteSimulatorScenario(WP_REST_Request $request): WP_REST_Response
    {
        /** @var \WPAccessPolicyManager\Application\Simulation\SimulationScenarioRepository $repo */
        $repo = $this->container->get(\WPAccessPolicyManager\Application\Simulation\SimulationScenarioRepository::class);
        $ok = $repo->delete((string) $request['id']);

        return new WP_REST_Response(['deleted' => $ok], $ok ? 200 : 404);
    }
    public function exportSimulatorScenarios(): WP_REST_Response
    {
        /** @var \WPAccessPolicyManager\Application\Simulation\SimulationScenarioRepository $repo */
        $repo = $this->container->get(\WPAccessPolicyManager\Application\Simulation\SimulationScenarioRepository::class);
        $rows = array_map(static fn ($s) => $s->toArray(), $repo->all());

        return new WP_REST_Response([
            'format' => 'wpapm_simulator_scenarios',
            'version' => 1,
            'exported_at' => gmdate('c'),
            'scenarios' => $rows,
        ]);
    }
    public function importSimulatorScenarios(WP_REST_Request $request): WP_REST_Response
    {
        $params = $request->get_json_params() ?: [];
        $incoming = is_array($params['scenarios'] ?? null) ? $params['scenarios'] : [];
        /** @var \WPAccessPolicyManager\Infrastructure\Simulation\OptionsSimulationScenarioRepository $repo */
        $repo = $this->container->get(\WPAccessPolicyManager\Infrastructure\Simulation\OptionsSimulationScenarioRepository::class);
        $imported = 0;
        foreach ($incoming as $row) {
            if (! is_array($row)) {
                continue;
            }
            $req = \WPAccessPolicyManager\Domain\Simulation\SimulationRequest::fromArray(
                is_array($row['request'] ?? null) ? $row['request'] : $row
            );
            $name = (string) ($row['name'] ?? __('Imported scenario', 'ncdlabs-site-access-policies'));
            $repo->create($name, $req);
            ++$imported;
        }

        return new WP_REST_Response(['imported' => $imported]);
    }
}
