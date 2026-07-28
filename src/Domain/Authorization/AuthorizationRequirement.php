<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Authorization;

/**
 * Authorization requirement snapshot. Tree is the evaluation truth; legacy fields preserved.
 *
 * @param array<string, mixed> $tree AuthzTree node
 * @param list<int> $userIds
 * @param list<string> $roles
 * @param list<string> $capabilities
 * @param list<int> $accessGroupIds
 * @param list<string> $emailDomains
 * @param list<int> $allowUserIds
 * @param list<int> $denyUserIds
 */
final readonly class AuthorizationRequirement
{
    /**
     * @param array<string, mixed> $tree
     * @param list<int> $userIds
     * @param list<string> $roles
     * @param list<string> $capabilities
     * @param list<int> $accessGroupIds
     * @param list<string> $emailDomains
     * @param list<int> $allowUserIds
     * @param list<int> $denyUserIds
     */
    public function __construct(
        public int $version,
        public array $tree,
        public AuthorizationMode $legacyMode,
        public array $userIds,
        public array $roles,
        public array $capabilities,
        public array $accessGroupIds,
        public array $emailDomains,
        public array $allowUserIds,
        public array $denyUserIds,
    ) {
    }

    public function isAllowAll(): bool
    {
        if ($this->legacyMode === AuthorizationMode::AllowAll) {
            return true;
        }

        return ($this->tree['op'] ?? '') === 'pred'
            && ($this->tree['type'] ?? '') === 'allow_all';
    }
}
