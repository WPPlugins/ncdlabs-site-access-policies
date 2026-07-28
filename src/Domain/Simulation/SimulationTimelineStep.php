<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Simulation;

/**
 * One timeline step for simulator presentation and evaluation trace.
 *
 * @param array<string, mixed> $diagnostics
 */
final readonly class SimulationTimelineStep
{
    /**
     * @param array<string, mixed> $diagnostics
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $kind,
        public string $status,
        public array $diagnostics = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'kind' => $this->kind,
            'status' => $this->status,
            'diagnostics' => $this->diagnostics,
        ];
    }
}
