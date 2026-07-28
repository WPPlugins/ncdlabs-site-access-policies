<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Condition;

use WPAccessPolicyManager\Domain\Condition\ConditionComposition;
use WPAccessPolicyManager\Domain\Condition\ConditionDefinition;
use WPAccessPolicyManager\Domain\Condition\ConditionSet;
use WPAccessPolicyManager\Domain\Condition\ConditionType;
use WPAccessPolicyManager\Domain\Policy\ScopeDefinition;
use WPAccessPolicyManager\Domain\Policy\ScopeType;

/**
 * Builds a ConditionSet from a policy ScopeDefinition (or explicit definitions).
 */
final class ScopeConditionSetFactory
{
    public function fromScope(ScopeDefinition $scope): ConditionSet
    {
        if ($scope->unknownPersistedType) {
            return new ConditionSet(ConditionComposition::All, []);
        }

        $definitions = $scope->conditions;
        if ($definitions === []) {
            $definitions = $this->definitionsFromScopeType($scope);
        }

        return new ConditionSet(ConditionComposition::All, $definitions);
    }

    /**
     * @return list<ConditionDefinition>
     */
    private function definitionsFromScopeType(ScopeDefinition $scope): array
    {
        return match ($scope->type) {
            ScopeType::EntireSite => [new ConditionDefinition(ConditionType::EntireSite, [])],
            ScopeType::ExactHostname => [new ConditionDefinition(ConditionType::Hostname, [
                'pattern' => $scope->value,
                'wildcard' => false,
            ])],
            ScopeType::WildcardHostname => [new ConditionDefinition(ConditionType::Hostname, [
                'pattern' => $scope->value,
                'wildcard' => true,
            ])],
            ScopeType::ExactPath => [new ConditionDefinition(ConditionType::Path, [
                'pattern' => $scope->value,
                'wildcard' => false,
            ])],
            ScopeType::WildcardPath => [new ConditionDefinition(ConditionType::Path, [
                'pattern' => $scope->value,
                'wildcard' => true,
            ])],
            ScopeType::HostnameAndPath => [new ConditionDefinition(ConditionType::HostnameAndPath, [
                'pattern' => $scope->value,
            ])],
        };
    }
}
