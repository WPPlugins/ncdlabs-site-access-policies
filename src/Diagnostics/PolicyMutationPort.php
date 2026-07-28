<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Diagnostics;

interface PolicyMutationPort
{
    public function find(int $id): ?array;

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): ?array;
}
