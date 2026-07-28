<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Condition;

/**
 * Compact outcome status for a single condition evaluation.
 */
enum ConditionOutcome: string
{
    case Match = 'match';
    case NoMatch = 'no_match';
    case InvalidConfiguration = 'invalid_configuration';
    case Unsupported = 'unsupported';
    case Skipped = 'skipped';
    case Error = 'error';
}
