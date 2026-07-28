<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Policy;

use WPAccessPolicyManager\Domain\Policy\PolicySnapshot;

/**
 * Domain-facing policy load contract for evaluation.
 */
interface PolicySnapshotRepository
{
    /**
     * Enabled / observe-only (+ default) in stable evaluation order.
     *
     * @return list<PolicySnapshot>
     */
    public function findEnabledInEvaluationOrder(): array;

    public function findDefaultPolicy(): ?PolicySnapshot;
}
