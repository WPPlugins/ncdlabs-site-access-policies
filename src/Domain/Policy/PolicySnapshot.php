<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Policy;

use WPAccessPolicyManager\Domain\Authentication\AuthenticationRequirement;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRequirement;
use WPAccessPolicyManager\Domain\Behavior\BehaviorDefinition;
use WPAccessPolicyManager\Domain\Decision\PolicyEvaluationWarning;

/**
 * Immutable evaluation-time policy. Never mutated during evaluation.
 *
 * @param list<PolicyEvaluationWarning> $mappingWarnings
 */
final readonly class PolicySnapshot
{
    /**
     * @param list<PolicyEvaluationWarning> $mappingWarnings
     */
    public function __construct(
        public PolicyId $id,
        public string $name,
        public PolicyStatus $status,
        public bool $enabled,
        public bool $isDraft,
        public bool $observeOnly,
        public bool $isDefault,
        public int $sortOrder,
        public ScopeDefinition $scope,
        public AuthenticationRequirement $authentication,
        public AuthorizationRequirement $authorization,
        public BehaviorDefinition $behavior,
        public ?string $startsAt,
        public ?string $endsAt,
        public bool $setupGenerated,
        public array $mappingWarnings = [],
        public bool $mappingFailed = false,
    ) {
    }

    /**
     * Active when status is evaluable and the UTC schedule window (if any) includes $now.
     * Status `scheduled` is active only inside [starts_at, ends_at].
     * Before start / after end → inactive (treated as not yet active / expired).
     */
    public function isActiveForEvaluation(\DateTimeImmutable $now): bool
    {
        $timestamp = $now->getTimestamp();

        if ($this->startsAt !== null && $this->startsAt !== '') {
            $start = strtotime($this->startsAt . ' UTC');
            if ($start === false) {
                $start = strtotime($this->startsAt);
            }
            if ($start !== false && $start > $timestamp) {
                return false;
            }
        }

        if ($this->endsAt !== null && $this->endsAt !== '') {
            $end = strtotime($this->endsAt . ' UTC');
            if ($end === false) {
                $end = strtotime($this->endsAt);
            }
            if ($end !== false && $end < $timestamp) {
                return false;
            }
        }

        return in_array(
            $this->status,
            [PolicyStatus::Enabled, PolicyStatus::ObserveOnly, PolicyStatus::Scheduled],
            true
        ) || $this->isDefault;
    }
}
