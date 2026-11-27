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
            $parts[] = sprintf(
                /* translators: %s: matched policy name */
                __('This request matched policy \'%s\'.', 'ncdlabs-site-access-policies'),
                $name
            );
            if ($scope !== '') {
                $parts[] = $scope;
            }
        } else {
            $parts[] = __('No policy matched this request.', 'ncdlabs-site-access-policies');
        }

        if ($authn !== null) {
            $parts[] = $authn->message !== ''
                ? $authn->message
                : __('Authentication was evaluated.', 'ncdlabs-site-access-policies');
        }

        if ($authz !== null) {
            $parts[] = $authz->message !== ''
                ? $authz->message
                : __('Authorization was evaluated.', 'ncdlabs-site-access-policies');
        }

        if ($challenge !== null) {
            $parts[] = $challenge->message !== ''
                ? $challenge->message
                : __('A challenge was selected.', 'ncdlabs-site-access-policies');
        }

        $parts[] = match ($outcome) {
            'allow', 'observe_only_allow' => __('Therefore access was granted.', 'ncdlabs-site-access-policies'),
            'deny', 'configuration_error' => __('Therefore access was denied.', 'ncdlabs-site-access-policies'),
            'challenge_required' => __('Therefore a challenge is required.', 'ncdlabs-site-access-policies'),
            default => $trace->reasonCode !== null && $trace->reasonCode !== ''
                ? sprintf(
                    /* translators: %s: final decision reason code */
                    __('Final reason: %s.', 'ncdlabs-site-access-policies'),
                    $trace->reasonCode
                )
                : __('Evaluation completed.', 'ncdlabs-site-access-policies'),
        };

        return implode(' ', $parts);
    }
}
