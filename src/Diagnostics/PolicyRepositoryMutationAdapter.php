<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Diagnostics;

use WPAccessPolicyManager\Policy\PolicyRepository;

final class PolicyRepositoryMutationAdapter implements PolicyMutationPort
{
    public function __construct(private readonly PolicyRepository $policies)
    {
    }

    public function find(int $id): ?array
    {
        return $this->policies->find($id);
    }

    public function update(int $id, array $data): ?array
    {
        return $this->policies->update($id, $data);
    }
}
