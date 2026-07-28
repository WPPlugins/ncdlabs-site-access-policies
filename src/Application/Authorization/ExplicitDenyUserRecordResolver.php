<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Authorization;

interface ExplicitDenyUserRecordResolver
{
    public function isExplicitlyDenied(int $userId): bool;
}
