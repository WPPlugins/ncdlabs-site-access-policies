<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Policy;

use WPAccessPolicyManager\Application\Simulation\PolicySimulationService;

/**
 * REST / CLI response façade for policy simulation.
 * Evaluation is delegated entirely to DecisionEngine via PolicySimulationService.
 */
final class PolicySimulator
{
    public function __construct(
        private readonly PolicySimulationService $simulation,
    ) {
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function simulate(array $input): array
    {
        $report = $this->simulation->runFromArray($input);
        $array = $report->toArray();

        // Legacy keys consumed by Policy Wizard <pre> output.
        $legacyFinal = $report->outcome;
        if ($report->observeMode) {
            $would = (string) ($report->diagnostics['would_outcome'] ?? 'allow');
            $legacyFinal = 'observe_only_would_' . $would;
        } elseif ($report->outcome === 'challenge_required') {
            $legacyFinal = 'challenge';
        } elseif ($report->outcome === 'observe_only_allow') {
            $legacyFinal = 'observe_only_would_allow';
        }

        $authResult = 'n/a';
        if ($report->authenticationSatisfied) {
            $authResult = 'would_succeed';
        } elseif ($report->authenticationRequired) {
            $authResult = 'would_fail';
        }

        return array_merge($array, [
            'policies_evaluated' => $report->policiesEvaluated,
            'matched_policy' => $array['matched_policy'],
            'scope_match_reasoning' => $report->matchedPolicyId !== null
                ? sprintf('First match: %s', $report->matchedPolicyName)
                : 'No policy matched',
            'authentication_requirement' => array_map(
                static fn ($m) => is_object($m) && isset($m->value) ? $m->value : (string) $m,
                [],
            ),
            'authentication_result' => $authResult,
            'authorization_summary' => null,
            'authorization_result' => $report->authorizationAllowed ? 'allow' : ($report->authenticationRequired && ! $report->authenticationSatisfied ? 'n/a' : 'deny'),
            'authorization_trace' => [],
            'final_decision' => $legacyFinal,
            'redirect_or_behavior' => [],
            'audit_behavior' => 'standard',
            'report' => $array,
        ]);
    }
}
