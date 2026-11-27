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
            sprintf(
                /* translators: 1: request method, 2: host, 3: path */
                __('%1$s %2$s%3$s', 'ncdlabs-site-access-policies'),
                $request->method,
                $request->hostname,
                $request->path
            ),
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
                (string) ($row['name'] ?? __('Policy', 'ncdlabs-site-access-policies')),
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
            $steps[] = new SimulationTimelineStep('authn', __('Public allow (no authentication)', 'ncdlabs-site-access-policies'), 'authentication', 'satisfied');
        } elseif ($authn->sessionUsed) {
            $steps[] = new SimulationTimelineStep('authn', __('Plugin session satisfied authentication', 'ncdlabs-site-access-policies'), 'authentication', 'satisfied');
        } elseif ($authn->wordpressCandidate) {
            $steps[] = new SimulationTimelineStep('authn', __('WordPress login candidate', 'ncdlabs-site-access-policies'), 'authentication', 'partial', [
                'wordpress_candidate' => true,
            ]);
        } elseif ($authn->required) {
            $steps[] = new SimulationTimelineStep(
                'authn',
                $authn->satisfied ? __('Authentication satisfied', 'ncdlabs-site-access-policies') : __('Authentication required', 'ncdlabs-site-access-policies'),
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
                    $authz->allowed ? __('Authorization allowed', 'ncdlabs-site-access-policies') : __('Authorization denied', 'ncdlabs-site-access-policies'),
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
                __('Authorization denied (challenge fall-through)', 'ncdlabs-site-access-policies'),
                'authorization',
                'denied',
                ['reason' => $authz->reasonCode->value, 'detail' => $authz->detail],
            );
        }

        if ($decision->isChallenge()) {
            $challengeType = match ($decision->challenge->type->value) {
                'password' => __('password', 'ncdlabs-site-access-policies'),
                'passkey' => __('passkey', 'ncdlabs-site-access-policies'),
                'recovery' => __('recovery', 'ncdlabs-site-access-policies'),
                default => $decision->challenge->type->value,
            };
            $steps[] = new SimulationTimelineStep(
                'challenge',
                sprintf(
                    /* translators: %s: challenge type */
                    __('Challenge selected: %s', 'ncdlabs-site-access-policies'),
                    $challengeType
                ),
                'challenge',
                'required',
                [
                    'strategy' => $decision->challenge->strategyId->value,
                    'presentation' => $decision->challenge->presentationType->value,
                ],
            );
        } elseif ($decision->isDeny()) {
            $steps[] = new SimulationTimelineStep('deny', __('Access denied', 'ncdlabs-site-access-policies'), 'outcome', 'denied');
        } elseif ($decision->observeMode) {
            $wouldOutcome = (string) ($decision->diagnostics['would_outcome'] ?? 'allow');
            $steps[] = new SimulationTimelineStep(
                'outcome',
                sprintf(
                    /* translators: %s: the outcome the policy would produce in observe mode. */
                    __('Observe mode — would %s', 'ncdlabs-site-access-policies'),
                    $wouldOutcome === 'deny' ? __('deny', 'ncdlabs-site-access-policies') : __('allow', 'ncdlabs-site-access-policies')
                ),
                'outcome',
                'observe',
            );
        } else {
            $steps[] = new SimulationTimelineStep('outcome', __('Allowed', 'ncdlabs-site-access-policies'), 'outcome', 'allowed');
        }

        return $steps;
    }
}
