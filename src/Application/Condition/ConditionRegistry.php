<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Condition;

use WPAccessPolicyManager\Domain\Condition\Condition;
use WPAccessPolicyManager\Domain\Condition\ConditionDefinition;
use WPAccessPolicyManager\Domain\Condition\ConditionReasonCode;
use WPAccessPolicyManager\Domain\Condition\InvalidCondition;

/**
 * Maps ConditionDefinition → executable Condition via registered factories.
 *
 * Extending: implement ConditionFactory, register it — Decision Engine untouched.
 */
final class ConditionRegistry
{
    /** @var list<ConditionFactory> */
    private array $factories = [];

    /**
     * @param list<ConditionFactory> $factories
     */
    public function __construct(array $factories = [])
    {
        foreach ($factories as $factory) {
            $this->register($factory);
        }
    }

    public function register(ConditionFactory $factory): void
    {
        $this->factories[] = $factory;
    }

    public function create(ConditionDefinition $definition): Condition
    {
        foreach ($this->factories as $factory) {
            if ($factory->supports($definition)) {
                $condition = $factory->create($definition);
                if ($definition->negated) {
                    // NOT reserved for later batches — mark unsupported rather than silently invert.
                    return new InvalidCondition(
                        $definition->type,
                        'Negated conditions are not enabled yet.',
                        ConditionReasonCode::UnsupportedCondition,
                    );
                }

                return $condition;
            }
        }

        return new InvalidCondition(
            $definition->type,
            'No factory registered for condition type ' . $definition->type->value,
            ConditionReasonCode::UnsupportedCondition,
        );
    }

    /**
     * @param list<ConditionDefinition> $definitions
     * @return list<Condition>
     */
    public function createMany(array $definitions): array
    {
        $out = [];
        foreach ($definitions as $definition) {
            $out[] = $this->create($definition);
        }

        return $out;
    }
}
