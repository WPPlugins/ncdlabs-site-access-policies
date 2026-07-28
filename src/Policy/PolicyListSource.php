<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Policy;

interface PolicyListSource
{
    /**
     * @return list<array<string, mixed>>
     */
    public function all(bool $enabledOnly = false): array;
}
