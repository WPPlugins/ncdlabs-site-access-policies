<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Decision;

enum PolicyMatchStatus: string
{
    case Matched = 'matched';
    case NotMatched = 'not_matched';
    case DefaultPolicy = 'default_policy';
}
