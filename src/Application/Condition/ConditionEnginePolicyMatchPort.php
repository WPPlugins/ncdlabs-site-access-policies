<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Condition;

use WPAccessPolicyManager\Application\Decision\ConditionEngine;
use WPAccessPolicyManager\Application\Policy\PolicyMatchPort;
use WPAccessPolicyManager\Domain\Policy\PolicySnapshot;
use WPAccessPolicyManager\Domain\Request\RequestContext;
use WPAccessPolicyManager\Application\Trace\EvaluationTraceContext;
use WPAccessPolicyManager\Domain\Trace\TraceEngine;
use WPAccessPolicyManager\Domain\Trace\TraceEventType;

/**
 * Policy matching via ConditionEngine.
 */
final class ConditionEnginePolicyMatchPort implements PolicyMatchPort
{
    public function __construct(
        private readonly ConditionEngine $engine,
        private readonly ScopeConditionSetFactory $sets = new ScopeConditionSetFactory(),
        private readonly EvaluationTraceContext $trace = new EvaluationTraceContext(),
    ) {
    }

    public function matches(PolicySnapshot $policy, RequestContext $context): bool
    {
        if ($policy->scope->unknownPersistedType) {
            if ($this->trace->isEnabled()) {
                $this->trace->record(
                    TraceEventType::ConfigurationWarning,
                    TraceEngine::Condition,
                    'Unknown persisted scope type',
                    diagnostics: ['policy_id' => $policy->id->id, 'policy_name' => $policy->name],
                );
            }

            return false;
        }

        return $this->engine->evaluate($this->sets->fromScope($policy->scope), $context)->matched;
    }
}
