<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Authentication;

enum AuthenticationMethodStatus: string
{
    case Satisfied = 'satisfied';
    case NotSatisfied = 'not_satisfied';
    case ChallengeRequired = 'challenge_required';
    case Unsupported = 'unsupported';
    case Invalid = 'invalid';
    case Error = 'error';
    case Skipped = 'skipped';
}
