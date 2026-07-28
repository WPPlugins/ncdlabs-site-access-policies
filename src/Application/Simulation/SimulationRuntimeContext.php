<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Simulation;

/**
 * Request-scoped simulation overrides. Never used by live Enforcement.
 * Active only while PolicySimulationService::simulate runs.
 */
final class SimulationRuntimeContext
{
    private bool $active = false;

    private ?int $validSessionPolicyId = null;

    /** @var list<int> */
    private array $accessGroupIds = [];

    private bool $emailDomainOk = false;

    private bool $authorizedUser = false;

    public function begin(
        ?int $validSessionPolicyId = null,
        array $accessGroupIds = [],
        bool $emailDomainOk = false,
        bool $authorizedUser = false,
    ): void {
        $this->active = true;
        $this->validSessionPolicyId = $validSessionPolicyId;
        $this->accessGroupIds = array_values(array_filter(array_map('intval', $accessGroupIds), static fn (int $id): bool => $id > 0));
        $this->emailDomainOk = $emailDomainOk;
        $this->authorizedUser = $authorizedUser;
    }

    public function end(): void
    {
        $this->active = false;
        $this->validSessionPolicyId = null;
        $this->accessGroupIds = [];
        $this->emailDomainOk = false;
        $this->authorizedUser = false;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function hasValidSessionForPolicy(int $policyId): bool
    {
        if (! $this->active || $this->validSessionPolicyId === null) {
            return false;
        }

        return $this->validSessionPolicyId === $policyId || $this->validSessionPolicyId === 0;
    }

    /**
     * @return list<int>
     */
    public function accessGroupIds(): array
    {
        return $this->accessGroupIds;
    }

    public function emailDomainOk(): bool
    {
        return $this->active && $this->emailDomainOk;
    }

    public function authorizedUser(): bool
    {
        return $this->active && $this->authorizedUser;
    }
}
