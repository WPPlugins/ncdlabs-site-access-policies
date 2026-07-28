<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Authorization;

enum AuthorizationRuleStatus: string
{
    case Allowed = 'allowed';
    case Denied = 'denied';
    case NoMatch = 'no_match';
    case NotApplicable = 'not_applicable';
    case Unsupported = 'unsupported';
    case Invalid = 'invalid';
    case Error = 'error';
    case Skipped = 'skipped';
}
