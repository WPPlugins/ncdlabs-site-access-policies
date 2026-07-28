<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Condition;

use WPAccessPolicyManager\Application\Decision\ConditionEngine;
use WPAccessPolicyManager\Domain\Condition\Condition;
use WPAccessPolicyManager\Domain\Condition\ConditionComposition;
use WPAccessPolicyManager\Domain\Condition\ConditionOutcome;
use WPAccessPolicyManager\Domain\Condition\ConditionReasonCode;
use WPAccessPolicyManager\Domain\Condition\ConditionResult;
use WPAccessPolicyManager\Domain\Condition\ConditionSet;
use WPAccessPolicyManager\Domain\Decision\ConditionSetResult;
use WPAccessPolicyManager\Domain\Request\RequestContext;
use WPAccessPolicyManager\Application\Trace\EvaluationTraceContext;
use WPAccessPolicyManager\Domain\Trace\TraceEngine;
use WPAccessPolicyManager\Domain\Trace\TraceEventType;

/**
 * Evaluates ConditionSets. Knows nothing about authn/authz/sessions.
 */
final class DefaultConditionEngine implements ConditionEngine
{
    public function __construct(
        private readonly ConditionRegistry $registry,
        private readonly EvaluationTraceContext $trace = new EvaluationTraceContext(),
    ) {
    }

    public function evaluate(ConditionSet $conditions, RequestContext $context): ConditionSetResult
    {
        $t0 = $this->trace->isEnabled() ? hrtime(true) : 0;
        $executable = $this->registry->createMany($conditions->conditions);
        $result = $this->evaluateExecutable($conditions->composition, $executable, $context);
        if ($this->trace->isEnabled()) {
            $this->trace->record(
                TraceEventType::ConditionEvaluated,
                TraceEngine::Condition,
                $result->matched ? 'Conditions matched' : 'Conditions did not match',
                $result->reasonCode->value,
                (hrtime(true) - $t0) / 1e6,
                [
                    'matched' => $result->matched,
                    'composition' => $conditions->composition->value,
                    'condition_count' => count($conditions->conditions),
                ],
            );
        }

        return $result;
    }

    /**
     * @param list<Condition> $conditions
     */
    public function evaluateExecutable(
        ConditionComposition $composition,
        array $conditions,
        RequestContext $context,
    ): ConditionSetResult {
        if ($conditions === []) {
            return match ($composition) {
                ConditionComposition::All => new ConditionSetResult(
                    true,
                    $composition,
                    [],
                    ConditionReasonCode::EmptySetAll,
                    ['note' => 'Vacuous ALL match'],
                ),
                ConditionComposition::Any => new ConditionSetResult(
                    false,
                    $composition,
                    [],
                    ConditionReasonCode::EmptySetAny,
                    ['note' => 'Vacuous ANY failure'],
                ),
            };
        }

        $results = [];
        foreach ($conditions as $condition) {
            $results[] = $condition->evaluate($context);
        }

        return match ($composition) {
            ConditionComposition::All => $this->aggregateAll($results, $composition),
            ConditionComposition::Any => $this->aggregateAny($results, $composition),
        };
    }

    /**
     * @param list<ConditionResult> $results
     */
    private function aggregateAll(array $results, ConditionComposition $composition): ConditionSetResult
    {
        foreach ($results as $result) {
            if ($result->outcome === ConditionOutcome::InvalidConfiguration
                || $result->outcome === ConditionOutcome::Unsupported
                || $result->outcome === ConditionOutcome::Error) {
                return new ConditionSetResult(
                    false,
                    $composition,
                    $results,
                    ConditionReasonCode::ConfigurationError,
                    [
                        'failed_type' => $result->type->value,
                        'failed_reason' => $result->reasonCode->value,
                    ],
                );
            }
            if (! $result->matched) {
                return new ConditionSetResult(
                    false,
                    $composition,
                    $results,
                    ConditionReasonCode::SetAllFailed,
                    [
                        'failed_type' => $result->type->value,
                        'failed_reason' => $result->reasonCode->value,
                    ],
                );
            }
        }

        return new ConditionSetResult(
            true,
            $composition,
            $results,
            ConditionReasonCode::SetAllMatched,
        );
    }

    /**
     * @param list<ConditionResult> $results
     */
    private function aggregateAny(array $results, ConditionComposition $composition): ConditionSetResult
    {
        $sawConfigError = false;
        foreach ($results as $result) {
            if ($result->matched) {
                return new ConditionSetResult(
                    true,
                    $composition,
                    $results,
                    ConditionReasonCode::SetAnyMatched,
                    ['matched_type' => $result->type->value],
                );
            }
            if ($result->outcome === ConditionOutcome::InvalidConfiguration
                || $result->outcome === ConditionOutcome::Unsupported
                || $result->outcome === ConditionOutcome::Error) {
                $sawConfigError = true;
            }
        }

        return new ConditionSetResult(
            false,
            $composition,
            $results,
            $sawConfigError ? ConditionReasonCode::ConfigurationError : ConditionReasonCode::SetAnyFailed,
        );
    }
}
