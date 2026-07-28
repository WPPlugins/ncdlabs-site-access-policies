<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Decision;

/**
 * Final access outcome for a request. Not a boolean.
 */
enum DecisionOutcome: string
{
    case Allow = 'allow';
    case Deny = 'deny';
    case ChallengeRequired = 'challenge_required';
    case ObserveOnlyAllow = 'observe_only_allow';
    case ConfigurationError = 'configuration_error';
}
