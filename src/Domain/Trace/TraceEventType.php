<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Trace;

/**
 * Canonical evaluation-trace event types (one model for Simulator, Diagnostics, Audit).
 */
enum TraceEventType: string
{
    case RequestStarted = 'request_started';
    case PolicyLoaded = 'policy_loaded';
    case PolicySkipped = 'policy_skipped';
    case PolicyMatched = 'policy_matched';
    case PolicyNoMatch = 'policy_no_match';
    case ConditionEvaluated = 'condition_evaluated';
    case AuthenticationEvaluated = 'authentication_evaluated';
    case AuthorizationEvaluated = 'authorization_evaluated';
    case ChallengeSelected = 'challenge_selected';
    case AccessGranted = 'access_granted';
    case AccessDenied = 'access_denied';
    case ChallengeRequired = 'challenge_required';
    case ConfigurationWarning = 'configuration_warning';
    case PerformanceWarning = 'performance_warning';
    case EvaluationCompleted = 'evaluation_completed';
}
