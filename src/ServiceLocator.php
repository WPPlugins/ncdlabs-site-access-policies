<?php

declare(strict_types=1);

namespace WPAccessPolicyManager;

/**
 * Narrow locator used by presentation and REST wiring.
 */
interface ServiceLocator
{
    public function get(string $id): mixed;
}
