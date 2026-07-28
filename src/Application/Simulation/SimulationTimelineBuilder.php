<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Simulation;

use WPAccessPolicyManager\Domain\Decision\AccessDecision;
use WPAccessPolicyManager\Domain\Decision\DecisionOutcome;
use WPAccessPolicyManager\Domain\Simulation\SimulationRequest;
use WPAccessPolicyManager\Domain\Simulation\SimulationTimelineStep;

/**
 * Builds deterministic timeline data from AccessDecision (Presentation renders it).
 */
final class SimulationTimelineBuilder
{
    /**
     * @return list<SimulationTimelineStep>
     */
    public function build(AccessDecision $decision, SimulationRequest $request): array
    {
        $steps = [];
        $steps[] = new SimulationTimelineStep(
            'request',
            sprintf('%s %s%s', $request->method, $request->hostname, $request->path),
            'request',
            'info',
            [
                'logged_in' => $request->loggedIn,
                'observe' => $request->globalObserve,
            ],
        );

        $evaluated = is_array($decision->diagnostics['evaluated'] ?? null)
            ? $decision->diagnostics['evaluated']
            : [];

        foreach ($evaluated as $i => $row) {
            if (! is_array($row)) {
                continue;
            }
            $matched = ! empty($row['matched']);
            $steps[] = new SimulationTimelineStep(
                'policy_' . (string) ($row['id'] ?? $i),
                (string) ($row['name'] ?? 'Policy'),
                'policy',
                $matched ? 'matched' : (! empty($row['skipped']) ? 'skipped' : 'no_match'),
                [
                    'policy_id' => $row['id'] ?? null,
                    'status' => $row['status'] ?? null,
                    'observe_only' => $row['observe_only'] ?? false,
                ],
            );
            if ($matched) {
                break;
            }
        }

        $authn = $decision->authentication;
        if ($authn->publicAllow) {
            $steps[] = new SimulationTimelineStep('authn', 'Public allow (no authentication)', 'authentication', 'satisfied');
        } elseif ($authn->sessionUsed) {
            $steps[] = new SimulationTimelineStep('authn', 'Plugin session satisfied authentication', 'authentication', 'satisfied');
        } elseif ($authn->wordpressCandidate) {
            $steps[] = new SimulationTimelineStep('authn', 'WordPress login candidate', 'authentication', 'partial', [
                'wordpress_candidate' => true,
            ]);
        } elseif ($authn->required) {
            $steps[] = new SimulationTimelineStep(
                'authn',
                $authn->satisfied ? 'Authentication satisfied' : 'Authentication required',
                'authentication',
                $authn->satisfied ? 'satisfied' : 'required',
                [
                    'reason' => $authn->authenticationReasonCode->value ?? $authn->reasonCode->value,
                    'methods' => array_map(static fn ($m) => $m->value, $authn->requiredMethods),
                ],
            );
        }

        $authz = $decision->authorization;
        if ($decision->outcome === DecisionOutcome::Allow || $decision->outcome === DecisionOutcome::ObserveOnlyAllow) {
            if ($authn->wordpressCandidate || ($authz->decision !== null)) {
                $steps[] = new SimulationTimelineStep(
                    'authz',
                    $authz->allowed ? 'Authorization allowed' : 'Authorization denied',
                    'authorization',
                    $authz->allowed ? 'allowed' : 'denied',
                    [
                        'reason' => $authz->reasonCode->value,
                        'detail' => $authz->detail,
                    ],
                );
            }
        } elseif (! $authz->allowed && $authz->detail !== '' && $authz->detail !== 'not_applicable') {
            $steps[] = new SimulationTimelineStep(
                'authz',
                'Authorization denied (challenge fall-through)',
                'authorization',
                'denied',
                ['reason' => $authz->reasonCode->value, 'detail' => $authz->detail],
            );
        }

        if ($decision->isChallenge()) {
            $steps[] = new SimulationTimelineStep(
                'challenge',
                'Challenge selected: ' . $decision->challenge->type->value,
                'challenge',
                'required',
                [
                    'strategy' => $decision->challenge->strategyId->value,
                    'presentation' => $decision->challenge->presentationType->value,
                ],
            );
        } elseif ($decision->isDeny()) {
            $steps[] = new SimulationTimelineStep('deny', 'Access denied', 'outcome', 'denied');
        } elseif ($decision->observeMode) {
            $steps[] = new SimulationTimelineStep(
                'outcome',
                'Observe mode — would ' . (string) ($decision->diagnostics['would_outcome'] ?? 'allow'),
                'outcome',
                'observe',
            );
        } else {
            $steps[] = new SimulationTimelineStep('outcome', 'Allowed', 'outcome', 'allowed');
        }

        return $steps;
    }
}
