<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Authorization;

interface AuthorizedUserRecordResolver
{
    public function isAuthorized(int $userId): bool;
}
