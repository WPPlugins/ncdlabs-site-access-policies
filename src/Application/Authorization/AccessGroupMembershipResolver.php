<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Authorization;

/**
 * Resolves Access Group membership without Domain calling WordPress/$wpdb.
 */
interface AccessGroupMembershipResolver
{
    /**
     * @param list<int> $groupIds
     */
    public function userInGroups(int $userId, array $groupIds): bool;
}
