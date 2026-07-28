<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Trace;

use WPAccessPolicyManager\Domain\Trace\EvaluationTrace;
use WPAccessPolicyManager\Domain\Trace\TraceEventType;

/**
 * Generates a natural-language explanation entirely from EvaluationTrace data.
 */
final class ExplainDecisionService
{
    public function explain(EvaluationTrace $trace): string
    {
        $parts = [];
        $matched = null;
        $authn = null;
        $authz = null;
        $challenge = null;
        $outcome = $trace->outcome;

        foreach ($trace->events as $event) {
            match ($event->type) {
                TraceEventType::PolicyMatched => $matched = $event,
                TraceEventType::AuthenticationEvaluated => $authn = $event,
                TraceEventType::AuthorizationEvaluated => $authz = $event,
                TraceEventType::ChallengeSelected => $challenge = $event,
                default => null,
            };
        }

        if ($matched !== null) {
            $name = (string) ($matched->diagnostics['policy_name'] ?? $matched->message);
            $scope = (string) ($matched->diagnostics['scope_note'] ?? '');
            $parts[] = sprintf("This request matched policy '%s'.", $name);
            if ($scope !== '') {
                $parts[] = $scope;
            }
        } else {
            $parts[] = 'No policy matched this request.';
        }

        if ($authn !== null) {
            $parts[] = $authn->message !== ''
                ? $authn->message
                : 'Authentication was evaluated.';
        }

        if ($authz !== null) {
            $parts[] = $authz->message !== ''
                ? $authz->message
                : 'Authorization was evaluated.';
        }

        if ($challenge !== null) {
            $parts[] = $challenge->message !== ''
                ? $challenge->message
                : 'A challenge was selected.';
        }

        $parts[] = match ($outcome) {
            'allow', 'observe_only_allow' => 'Therefore access was granted.',
            'deny', 'configuration_error' => 'Therefore access was denied.',
            'challenge_required' => 'Therefore a challenge is required.',
            default => $trace->reasonCode !== null && $trace->reasonCode !== ''
                ? 'Final reason: ' . $trace->reasonCode . '.'
                : 'Evaluation completed.',
        };

        return implode(' ', $parts);
    }
}
