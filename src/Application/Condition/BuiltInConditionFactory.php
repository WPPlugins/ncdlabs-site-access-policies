<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Condition;

use WPAccessPolicyManager\Domain\Condition\Condition;
use WPAccessPolicyManager\Domain\Condition\ConditionDefinition;
use WPAccessPolicyManager\Domain\Condition\ConditionReasonCode;
use WPAccessPolicyManager\Domain\Condition\ConditionType;
use WPAccessPolicyManager\Domain\Condition\EntireSiteCondition;
use WPAccessPolicyManager\Domain\Condition\HostnameAndPathCondition;
use WPAccessPolicyManager\Domain\Condition\HostnameCondition;
use WPAccessPolicyManager\Domain\Condition\InvalidCondition;
use WPAccessPolicyManager\Domain\Condition\PathCondition;

/**
 * Built-in Free edition scope condition factories.
 */
final class BuiltInConditionFactory implements ConditionFactory
{
    public function supports(ConditionDefinition $definition): bool
    {
        return in_array($definition->type, [
            ConditionType::EntireSite,
            ConditionType::Hostname,
            ConditionType::Path,
            ConditionType::HostnameAndPath,
        ], true);
    }

    public function create(ConditionDefinition $definition): Condition
    {
        return match ($definition->type) {
            ConditionType::EntireSite => new EntireSiteCondition(),
            ConditionType::Hostname => $this->hostname($definition),
            ConditionType::Path => $this->path($definition),
            ConditionType::HostnameAndPath => $this->hostAndPath($definition),
            default => new InvalidCondition(
                $definition->type,
                'Unsupported condition type for built-in factory.',
                ConditionReasonCode::UnsupportedCondition,
            ),
        };
    }

    private function hostname(ConditionDefinition $definition): Condition
    {
        $pattern = (string) ($definition->params['pattern'] ?? '');
        if ($pattern === '') {
            return new InvalidCondition(
                ConditionType::Hostname,
                'Hostname pattern is required.',
                ConditionReasonCode::ConfigurationError,
            );
        }

        return new HostnameCondition($pattern);
    }

    private function path(ConditionDefinition $definition): Condition
    {
        $pattern = (string) ($definition->params['pattern'] ?? '');
        if ($pattern === '' || ! str_starts_with($pattern, '/')) {
            return new InvalidCondition(
                ConditionType::Path,
                'Path pattern is required and must start with /.',
                ConditionReasonCode::ConfigurationError,
            );
        }

        return new PathCondition($pattern);
    }

    private function hostAndPath(ConditionDefinition $definition): Condition
    {
        $pattern = (string) ($definition->params['pattern'] ?? '');
        if ($pattern === '' || ! str_contains($pattern, '/')) {
            return new InvalidCondition(
                ConditionType::HostnameAndPath,
                'hostname_and_path pattern must include host and /path.',
                ConditionReasonCode::ConfigurationError,
            );
        }

        return new HostnameAndPathCondition($pattern);
    }
}
