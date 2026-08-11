<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Behavior;

/**
 * Currently supported persisted behavior fields only.
 */
final readonly class BehaviorDefinition
{
    public function __construct(
        public DefaultAction $defaultAction,
        public int $sessionDuration,
        public int $idleTimeout,
        public int $maxSessions,
        public string $redirect,
        public string $auditLevel,
        public string $loginUrl = '',
    ) {
    }

    public static function defaults(): self
    {
        return new self(
            DefaultAction::Allow,
            86400,
            3600,
            0,
            '',
            '',
            '',
        );
    }
}
