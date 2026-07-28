<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Infrastructure\Authorization;

use WPAccessPolicyManager\Application\Authorization\AccessGroupMembershipResolver;
use WPAccessPolicyManager\Application\Authorization\AuthorizedUserRecordResolver;
use WPAccessPolicyManager\Application\Authorization\EmailDomainAuthorizationResolver;
use WPAccessPolicyManager\Application\Authorization\ExplicitDenyUserRecordResolver;
use WPAccessPolicyManager\Application\Simulation\SimulationRuntimeContext;
use WPAccessPolicyManager\Authorization\AccessGroupService;
use WPAccessPolicyManager\Authorization\AuthorizationService;
use WPAccessPolicyManager\Authorization\EmailDomainService;
use WPAccessPolicyManager\Support\AddonRegistry;

/**
 * WordPress-backed membership / deny resolvers for Authorization Manager.
 * Honors SimulationRuntimeContext when a simulation is active (no DB side effects).
 */
final class WordpressAuthorizationResolvers implements
    ExplicitDenyUserRecordResolver,
    AuthorizedUserRecordResolver,
    AccessGroupMembershipResolver,
    EmailDomainAuthorizationResolver
{
    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly AccessGroupService $groups,
        private readonly EmailDomainService $emailDomains,
        private readonly ?SimulationRuntimeContext $simulation = null,
    ) {
    }

    public function isExplicitlyDenied(int $userId): bool
    {
        if ($this->simulation?->isActive()) {
            // Simulations never invent deny records unless modeled later.
            return false;
        }

        return $this->authorization->isUserExplicitlyDenied($userId);
    }

    public function isAuthorized(int $userId): bool
    {
        if ($this->simulation?->isActive()) {
            return $this->simulation->authorizedUser();
        }

        return $this->authorization->isUserAuthorizedRecord($userId);
    }

    public function userInGroups(int $userId, array $groupIds): bool
    {
        if ($this->simulation?->isActive()) {
            $have = $this->simulation->accessGroupIds();

            return (bool) array_intersect($groupIds, $have);
        }

        if (! AddonRegistry::instance()->has('access_groups')) {
            return false;
        }

        return $this->groups->userInGroups($userId, $groupIds);
    }

    public function domainAllowed(string $email): bool
    {
        if ($this->simulation?->isActive()) {
            return $this->simulation->emailDomainOk();
        }

        if (! AddonRegistry::instance()->has('email_domains')) {
            return false;
        }

        return $this->emailDomains->domainAllowed($email);
    }
}
