<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Infrastructure\Policy;

use WPAccessPolicyManager\Domain\Authentication\AuthenticationLogic;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethodId;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationRequirement;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationMode;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRequirement;
use WPAccessPolicyManager\Domain\Behavior\BehaviorDefinition;
use WPAccessPolicyManager\Domain\Behavior\DefaultAction;
use WPAccessPolicyManager\Domain\Condition\ConditionDefinition;
use WPAccessPolicyManager\Domain\Condition\ConditionType;
use WPAccessPolicyManager\Domain\Decision\PolicyEvaluationWarning;
use WPAccessPolicyManager\Domain\Policy\PolicyId;
use WPAccessPolicyManager\Domain\Policy\PolicySnapshot;
use WPAccessPolicyManager\Domain\Policy\PolicyStatus;
use WPAccessPolicyManager\Domain\Policy\ScopeDefinition;
use WPAccessPolicyManager\Domain\Policy\ScopeType;
use WPAccessPolicyManager\Support\TypedLists;

/**
 * Single persisted hydrated-array → PolicySnapshot mapper.
 */
final class PolicySnapshotMapper
{
    /**
     * @param array<string, mixed> $policy Hydrated PolicyRepository row
     */
    public function fromPersistedArray(array $policy): PolicySnapshot
    {
        $warnings = [];

        $id = (int) ($policy['id'] ?? 0);
        $uuid = (string) ($policy['uuid'] ?? '');
        $name = (string) ($policy['name'] ?? '');
        $isDefault = ! empty($policy['is_default']);
        $observeOnly = ! empty($policy['observe_only']);
        $sortOrder = (int) ($policy['sort_order'] ?? 0);

        $statusRaw = (string) ($policy['status'] ?? 'draft');
        $status = PolicyStatus::tryFromPersisted($statusRaw);
        if ($status === null) {
            $warnings[] = new PolicyEvaluationWarning(
                'unknown_status',
                __('Unknown policy status; treating as disabled for non-default policies.', 'ncdlabs-site-access-policies'),
                'status',
            );
            $status = $isDefault ? PolicyStatus::Enabled : PolicyStatus::Disabled;
        }

        if ($status === PolicyStatus::ObserveOnly) {
            $observeOnly = true;
        }

        $scope = $this->mapScope($policy, $warnings);
        $authentication = $this->mapAuthentication($policy, $warnings);
        $authorization = $this->mapAuthorization($policy, $warnings);
        $behavior = $this->mapBehavior($policy, $warnings);

        $startsAt = isset($policy['starts_at']) && $policy['starts_at'] !== null && $policy['starts_at'] !== ''
            ? (string) $policy['starts_at']
            : null;
        $endsAt = isset($policy['ends_at']) && $policy['ends_at'] !== null && $policy['ends_at'] !== ''
            ? (string) $policy['ends_at']
            : null;

        $setupGenerated = ! empty($policy['setup_generated'])
            || ! empty($policy['is_setup'])
            || (isset($policy['metadata']['setup']) && $policy['metadata']['setup']);

        $enabled = $isDefault
            || $status === PolicyStatus::Enabled
            || $status === PolicyStatus::ObserveOnly
            || $observeOnly;

        return new PolicySnapshot(
            new PolicyId($id, $uuid),
            $name,
            $status,
            $enabled,
            $status === PolicyStatus::Draft,
            $observeOnly,
            $isDefault,
            $sortOrder,
            $scope,
            $authentication,
            $authorization,
            $behavior,
            $startsAt,
            $endsAt,
            (bool) $setupGenerated,
            $warnings,
            false,
        );
    }

    /**
     * @param array<string, mixed> $policy
     * @param list<PolicyEvaluationWarning> $warnings
     */
    private function mapScope(array $policy, array &$warnings): ScopeDefinition
    {
        $rawType = (string) ($policy['scope_type'] ?? 'entire_site');
        $value = (string) ($policy['scope_value'] ?? '');
        $type = ScopeType::tryFromPersisted($rawType, $value);

        if ($type === null) {
            $warnings[] = new PolicyEvaluationWarning(
                'unknown_scope_type',
                sprintf(
                    /* translators: %s: stored scope type */
                    __('Unknown scope_type "%s"; snapshot marked unknown (matcher will not match).', 'ncdlabs-site-access-policies'),
                    $rawType
                ),
                'scope_type',
            );

            return new ScopeDefinition(
                ScopeType::EntireSite,
                $value,
                [],
                true,
                $rawType,
            );
        }

        $conditions = match ($type) {
            ScopeType::EntireSite => [new ConditionDefinition(ConditionType::EntireSite, [])],
            ScopeType::ExactHostname, ScopeType::WildcardHostname => [
                new ConditionDefinition(ConditionType::Hostname, [
                    'pattern' => $value,
                    'wildcard' => $type === ScopeType::WildcardHostname,
                ]),
            ],
            ScopeType::ExactPath, ScopeType::WildcardPath => [
                new ConditionDefinition(ConditionType::Path, [
                    'pattern' => $value,
                    'wildcard' => $type === ScopeType::WildcardPath,
                ]),
            ],
            ScopeType::HostnameAndPath => [
                new ConditionDefinition(ConditionType::HostnameAndPath, ['pattern' => $value]),
            ],
        };

        return new ScopeDefinition($type, $value, $conditions, false, $rawType);
    }

    /**
     * @param array<string, mixed> $policy
     * @param list<PolicyEvaluationWarning> $warnings
     */
    private function mapAuthentication(array $policy, array &$warnings): AuthenticationRequirement
    {
        $rawMethods = is_array($policy['auth_methods'] ?? null) ? $policy['auth_methods'] : [];
        $methods = [];
        $unknown = [];
        foreach ($rawMethods as $method) {
            $methodStr = (string) $method;
            $mapped = AuthenticationMethodId::tryFromPersisted($methodStr);
            if ($mapped === null) {
                $unknown[] = $methodStr;
                $warnings[] = new PolicyEvaluationWarning(
                    'unknown_auth_method',
                    sprintf(
                        /* translators: %s: stored authentication method */
                        __('Unknown auth method "%s".', 'ncdlabs-site-access-policies'),
                        $methodStr
                    ),
                    'auth_methods',
                );
                continue;
            }
            $methods[] = $mapped;
        }

        $passwordId = isset($policy['password_id']) && (int) $policy['password_id'] > 0
            ? (int) $policy['password_id']
            : null;

        return new AuthenticationRequirement(
            $methods,
            AuthenticationLogic::fromPersisted((string) ($policy['auth_mode'] ?? 'any')),
            $passwordId,
            $unknown,
        );
    }

    /**
     * @param array<string, mixed> $policy
     * @param list<PolicyEvaluationWarning> $warnings
     */
    private function mapAuthorization(array $policy, array &$warnings): AuthorizationRequirement
    {
        $authz = is_array($policy['authz'] ?? null) ? $policy['authz'] : [];
        if ($authz === []) {
            $warnings[] = new PolicyEvaluationWarning(
                'empty_authz',
                __('Missing authz payload; using default_deny empty tree.', 'ncdlabs-site-access-policies'),
                'authz',
            );
        }

        $tree = is_array($authz['tree'] ?? null) ? $authz['tree'] : ['op' => 'and', 'children' => []];
        $legacyMode = AuthorizationMode::fromPersisted((string) ($authz['mode'] ?? 'default_deny'));

        return new AuthorizationRequirement(
            (int) ($authz['version'] ?? 2),
            $tree,
            $legacyMode,
            $this->intList($authz['users'] ?? []),
            $this->stringList($authz['roles'] ?? []),
            $this->stringList($authz['capabilities'] ?? []),
            $this->intList($authz['access_groups'] ?? []),
            $this->stringList($authz['email_domains'] ?? []),
            $this->intList($authz['allow_users'] ?? []),
            $this->intList($authz['deny_users'] ?? []),
        );
    }

    /**
     * @param array<string, mixed> $policy
     * @param list<PolicyEvaluationWarning> $warnings
     */
    private function mapBehavior(array $policy, array &$warnings): BehaviorDefinition
    {
        $behavior = is_array($policy['behavior'] ?? null) ? $policy['behavior'] : [];
        $defaults = BehaviorDefinition::defaults();

        $actionRaw = (string) ($behavior['default_action'] ?? 'allow');
        if ($actionRaw !== '' && DefaultAction::tryFrom($actionRaw) === null) {
            $warnings[] = new PolicyEvaluationWarning(
                'unknown_default_action',
                __('Unknown default_action; falling back to allow.', 'ncdlabs-site-access-policies'),
                'behavior.default_action',
            );
        }

        return new BehaviorDefinition(
            DefaultAction::fromPersisted($actionRaw),
            (int) ($behavior['session_duration'] ?? $defaults->sessionDuration),
            (int) ($behavior['idle_timeout'] ?? $defaults->idleTimeout),
            (int) ($behavior['max_sessions'] ?? $defaults->maxSessions),
            (string) ($behavior['redirect'] ?? ''),
            (string) ($behavior['audit_level'] ?? ''),
            (string) ($behavior['login_url'] ?? ''),
        );
    }

    /**
     * @param mixed $values
     * @return list<int>
     */
    private function intList(mixed $values): array
    {
        return TypedLists::positiveInts($values);
    }

    /**
     * @param mixed $values
     * @return list<string>
     */
    private function stringList(mixed $values): array
    {
        return TypedLists::nonEmptyStrings($values);
    }

    /**
     * Presentation array for ChallengeRenderer / session create (hydrated policy shape).
     *
     * @return array<string, mixed>
     */
    public function toPresentationArray(PolicySnapshot $snapshot): array
    {
        $methods = [];
        foreach ($snapshot->authentication->methods as $method) {
            $methods[] = $method->value;
        }

        return [
            'id' => $snapshot->id->id,
            'uuid' => $snapshot->id->uuid,
            'name' => $snapshot->name,
            'status' => $snapshot->status->value,
            'is_default' => $snapshot->isDefault,
            'sort_order' => $snapshot->sortOrder,
            'scope_type' => $snapshot->scope->unknownPersistedType
                ? $snapshot->scope->rawPersistedType
                : $snapshot->scope->type->value,
            'scope_value' => $snapshot->scope->value,
            'auth_methods' => $methods,
            'auth_mode' => $snapshot->authentication->logic->value,
            'password_id' => $snapshot->authentication->passwordId,
            'authz' => [
                'version' => $snapshot->authorization->version,
                'tree' => $snapshot->authorization->tree,
                'mode' => $snapshot->authorization->legacyMode->value,
                'roles' => $snapshot->authorization->roles,
                'capabilities' => $snapshot->authorization->capabilities,
                'users' => $snapshot->authorization->userIds,
                'access_groups' => $snapshot->authorization->accessGroupIds,
                'allow_users' => $snapshot->authorization->allowUserIds,
                'deny_users' => $snapshot->authorization->denyUserIds,
            ],
            'behavior' => [
                'default_action' => $snapshot->behavior->defaultAction->value,
                'session_duration' => $snapshot->behavior->sessionDuration,
                'idle_timeout' => $snapshot->behavior->idleTimeout,
                'max_sessions' => $snapshot->behavior->maxSessions,
                'redirect' => $snapshot->behavior->redirect,
                'audit_level' => $snapshot->behavior->auditLevel,
                'login_url' => $snapshot->behavior->loginUrl,
            ],
            'observe_only' => $snapshot->observeOnly,
            'starts_at' => $snapshot->startsAt,
            'ends_at' => $snapshot->endsAt,
        ];
    }
}
