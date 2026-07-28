<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Authentication;

/**
 * Overall authentication evaluation status (not a boolean).
 */
enum AuthenticationDecisionStatus: string
{
    case NotRequired = 'not_required';
    case Satisfied = 'satisfied';
    case ChallengeRequired = 'challenge_required';
    case Unsatisfied = 'unsatisfied';
    case UnsupportedConfiguration = 'unsupported_configuration';
    case InvalidConfiguration = 'invalid_configuration';
    case Error = 'error';
}
