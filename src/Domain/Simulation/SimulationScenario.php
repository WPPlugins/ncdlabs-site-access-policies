<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Simulation;

/**
 * Saved simulation scenario (options-backed).
 *
 * @param array<string, mixed> $lastReport Optional last run snapshot for diff
 */
final readonly class SimulationScenario
{
    /**
     * @param array<string, mixed> $lastReport
     */
    public function __construct(
        public string $id,
        public string $name,
        public SimulationRequest $request,
        public string $createdAt,
        public string $updatedAt,
        public array $lastReport = [],
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $request = SimulationRequest::fromArray(is_array($data['request'] ?? null) ? $data['request'] : $data);

        return new self(
            (string) ($data['id'] ?? ''),
            (string) ($data['name'] ?? 'Untitled scenario'),
            $request,
            (string) ($data['created_at'] ?? ''),
            (string) ($data['updated_at'] ?? ''),
            is_array($data['last_report'] ?? null) ? $data['last_report'] : [],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'request' => $this->request->toArray(),
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            'last_report' => $this->lastReport,
        ];
    }
}
