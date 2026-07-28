<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Condition;

enum ConditionComposition: string
{
    case All = 'all';
    case Any = 'any';
}
