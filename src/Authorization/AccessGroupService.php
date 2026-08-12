<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Authorization;

use WPAccessPolicyManager\Support\FeatureUnavailableException;

/**
 * Free stub — Access Groups ship in Premium (Pro).
 */
class AccessGroupService
{
    public function assertPro(): void
    {
        throw new FeatureUnavailableException('pro', 'access_groups');
    }

    public function list(): array
    {
        return [];
    }

    public function create(array $data): array
    {
        unset($data);
        $this->assertPro();

        return [];
    }

    public function find(int $id): ?array
    {
        unset($id);

        return null;
    }

    public function update(int $id, array $data): ?array
    {
        unset($id, $data);
        $this->assertPro();

        return null;
    }

    public function delete(int $id): void
    {
        unset($id);
        $this->assertPro();
    }

    public function addMember(int $groupId, string $type, string $value): void
    {
        unset($groupId, $type, $value);
        $this->assertPro();
    }

    public function removeMember(int $groupId, string $type, string $value): void
    {
        unset($groupId, $type, $value);
        $this->assertPro();
    }

    /** @param list<int> $groupIds */
    public function userInGroups(int $userId, array $groupIds): bool
    {
        unset($userId, $groupIds);

        return false;
    }
}
