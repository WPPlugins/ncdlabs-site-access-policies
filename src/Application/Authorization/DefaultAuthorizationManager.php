<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Authorization;

use WPAccessPolicyManager\Authorization\AuthzTree;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationDecisionStatus;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationIdentity;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationReasonCode;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRequirement;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRuleId;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRuleRequirement;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRuleResult;
use WPAccessPolicyManager\Domain\Decision\AuthenticationDecision;
use WPAccessPolicyManager\Domain\Decision\AuthorizationDecision;
use WPAccessPolicyManager\Domain\Decision\DecisionReasonCode;
use WPAccessPolicyManager\Domain\Request\RequestContext;
use WPAccessPolicyManager\Application\Trace\EvaluationTraceContext;
use WPAccessPolicyManager\Domain\Trace\TraceEngine;
use WPAccessPolicyManager\Domain\Trace\TraceEventType;

/**
 * Production Authorization Manager.
 *
 * Precedence (matches AuthorizationService):
 * 1. DB explicit deny user record
 * 2. Policy deny_users
 * 3. AuthzTree boolean evaluation
 * 4. Legacy allow_users fallback
 * 5. Default deny (tree result)
 *
 * Nested AND/OR/NOT remains AuthzTree — not a flat rule OR.
 * Leaf AuthorizationRule classes provide diagnostics / unit semantics.
 */
final class DefaultAuthorizationManager implements AuthorizationManager
{
    public function __construct(
        private readonly AuthorizationRuleRegistry $registry,
        private readonly AuthorizationIdentityFactory $identities = new AuthorizationIdentityFactory(),
        private readonly ?ExplicitDenyUserRecordResolver $explicitDenyRecords = null,
        private readonly ?AuthorizedUserRecordResolver $authorizedUsers = null,
        private readonly ?AccessGroupMembershipResolver $groups = null,
        private readonly ?EmailDomainAuthorizationResolver $emailDomains = null,
        private readonly EvaluationTraceContext $trace = new EvaluationTraceContext(),
    ) {
    }

    public function evaluate(
        AuthorizationRequirement $requirement,
        AuthenticationDecision $authentication,
        RequestContext $context,
    ): AuthorizationDecision {
        $t0 = $this->trace->isEnabled() ? hrtime(true) : 0;
        $decision = $this->evaluateInternal($requirement, $authentication, $context);
        if ($this->trace->isEnabled()) {
            $msg = $decision->authorized
                ? 'Authorization succeeded'
                : 'Authorization denied';
            if ($decision->detail !== '' && $decision->detail !== 'not_applicable') {
                $msg .= ' (' . $decision->detail . ')';
            }
            $this->trace->record(
                TraceEventType::AuthorizationEvaluated,
                TraceEngine::Authorization,
                $msg,
                $decision->reasonCode->value,
                (hrtime(true) - $t0) / 1e6,
                [
                    'allowed' => $decision->authorized,
                    'detail' => $decision->detail,
                    'status' => $decision->status->value,
                ],
            );
        }

        return $decision;
    }

    private function evaluateInternal(
        AuthorizationRequirement $requirement,
        AuthenticationDecision $authentication,
        RequestContext $context,
    ): AuthorizationDecision {
        $identity = $this->identities->from($authentication, $context);
        $ruleResults = [];
        $warnings = [];

        $userId = $identity->wordpressUserId ?? 0;

        // 1) DB explicit deny
        if ($userId > 0 && $this->explicitDenyRecords !== null && $this->explicitDenyRecords->isExplicitlyDenied($userId)) {
            $denyRule = $this->registry->get(AuthorizationRuleId::ExplicitDeny);
            if ($denyRule !== null) {
                $ruleResults[] = $denyRule->evaluate(
                    new AuthorizationRuleRequirement(
                        AuthorizationRuleId::ExplicitDenyUserRecord,
                        ['user_record_denied' => true],
                    ),
                    $identity,
                    $authentication,
                    $context,
                );
            }

            return $this->denied(
                AuthorizationReasonCode::ExplicitDenyUserRecord,
                DecisionReasonCode::ExplicitlyDenied,
                'explicit_deny_user_record',
                $identity,
                $ruleResults,
                true,
                [AuthorizationRuleId::ExplicitDenyUserRecord],
                ['path' => 'explicit_deny_user_record', 'user_id' => $userId],
                $warnings,
            );
        }

        // 2) Policy deny_users
        $denyList = array_values(array_filter(array_map('intval', $requirement->denyUserIds), static fn (int $id): bool => $id > 0));
        if ($userId > 0 && in_array($userId, $denyList, true)) {
            $denyRule = $this->registry->get(AuthorizationRuleId::ExplicitDeny);
            if ($denyRule !== null) {
                $ruleResults[] = $denyRule->evaluate(
                    new AuthorizationRuleRequirement(AuthorizationRuleId::ExplicitDeny, ['ids' => $denyList]),
                    $identity,
                    $authentication,
                    $context,
                );
            }

            return $this->denied(
                AuthorizationReasonCode::ExplicitDenyMatched,
                DecisionReasonCode::ExplicitlyDenied,
                'explicit_deny',
                $identity,
                $ruleResults,
                true,
                [AuthorizationRuleId::ExplicitDeny],
                [
                    'path' => 'explicit_deny',
                    'user_id' => $userId,
                    'deny_users_count' => count($denyList),
                ],
                $warnings,
            );
        }

        // 3) AuthzTree (normalize mirrors AuthorizationService)
        $authzPayload = $this->toAuthzPayload($requirement);
        $normalized = AuthzTree::normalizeAuthz($authzPayload);
        $tree = is_array($normalized['tree'] ?? null)
            ? $normalized['tree']
            : AuthzTree::pred(AuthzTree::PRED_ALLOW_ALL);

        $engineContext = [
            'wp_user_id' => $userId,
            'password_ok' => $identity->passwordOk,
            'passkey_ok' => $identity->passkeyOk,
            'auth_method' => $identity->authMethod,
        ];

        $trace = [];
        try {
            $treeResult = AuthzTree::evaluate($tree, $engineContext, $this->resolvers($identity), true);
            if (isset($treeResult['trace']) && is_array($treeResult['trace'])) {
                $trace = $treeResult['trace'];
            }
        } catch (\Throwable $error) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('[WPAPM] Authorization tree evaluation failed (' . get_class($error) . ').');
            }
            return new AuthorizationDecision(
                AuthorizationDecisionStatus::Error,
                false,
                false,
                true,
                AuthorizationReasonCode::AuthorizationConfigurationInvalid,
                DecisionReasonCode::UserNotAuthorized,
                'authz_tree_error',
                $identity,
                [],
                [],
                $ruleResults,
                ['path' => 'tree_error', 'identity_type' => $identity->type],
                ['Authorization tree evaluation failed'],
            );
        }

        $treeAllowed = ! empty($treeResult['allowed']);
        $treeReason = (string) ($treeResult['reason'] ?? ($treeAllowed ? 'tree_allow' : 'tree_deny'));

        $ruleResults = array_merge(
            $ruleResults,
            $this->diagnosticLeafResults($tree, $identity, $authentication, $context),
        );

        if ($treeAllowed) {
            return $this->allowed(
                $this->mapServiceReason($treeReason),
                $this->mapDecisionReason($treeReason, true),
                $treeReason,
                $identity,
                $ruleResults,
                [AuthorizationRuleId::AuthzTree],
                [
                    'path' => 'tree_allow',
                    'tree_reason' => $treeReason,
                    'identity_type' => $identity->type,
                    'trace_steps' => count($trace),
                ],
                $warnings,
            );
        }

        // 4) Legacy allow_users after tree deny
        $allowList = array_values(array_filter(
            array_map('intval', $requirement->allowUserIds),
            static fn (int $id): bool => $id > 0,
        ));
        // normalizeAuthz may mirror allow into tree; still honor allowUserIds like Service.
        $normalizedAllow = array_map('intval', $normalized['allow_users'] ?? $allowList);
        if ($userId > 0 && in_array($userId, $normalizedAllow, true)) {
            $allowRule = $this->registry->get(AuthorizationRuleId::ExplicitAllow);
            if ($allowRule !== null) {
                $ruleResults[] = $allowRule->evaluate(
                    new AuthorizationRuleRequirement(AuthorizationRuleId::ExplicitAllow, ['ids' => $normalizedAllow]),
                    $identity,
                    $authentication,
                    $context,
                );
            }

            return $this->allowed(
                AuthorizationReasonCode::ExplicitAllowMatched,
                DecisionReasonCode::RoleAuthorized,
                'explicit_allow',
                $identity,
                $ruleResults,
                [AuthorizationRuleId::ExplicitAllow],
                [
                    'path' => 'explicit_allow',
                    'user_id' => $userId,
                ],
                $warnings,
            );
        }

        // 5) Default deny
        return $this->denied(
            AuthorizationReasonCode::DefaultDenyApplied,
            DecisionReasonCode::UserNotAuthorized,
            $treeReason !== '' ? $treeReason : 'tree_deny',
            $identity,
            $ruleResults,
            false,
            [AuthorizationRuleId::DefaultDeny],
            [
                'path' => 'default_deny',
                'tree_reason' => $treeReason,
                'identity_type' => $identity->type,
                'trace_steps' => count($trace),
            ],
            $warnings,
            true,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function toAuthzPayload(AuthorizationRequirement $requirement): array
    {
        return [
            // Use AuthzTree::VERSION so normalizeAuthz keeps the snapshot tree (does not rebuild from legacy mode).
            'version' => max($requirement->version, AuthzTree::VERSION),
            'tree' => $requirement->tree,
            'mode' => $requirement->legacyMode->value,
            'users' => $requirement->userIds,
            'roles' => $requirement->roles,
            'capabilities' => $requirement->capabilities,
            'access_groups' => $requirement->accessGroupIds,
            'allow_users' => $requirement->allowUserIds,
            'deny_users' => $requirement->denyUserIds,
        ];
    }

    /**
     * @return array<string, callable>
     */
    private function resolvers(AuthorizationIdentity $identity): array
    {
        return [
            'roles' => function (int $userId) use ($identity): array {
                if ($userId <= 0 || $userId !== ($identity->wordpressUserId ?? 0)) {
                    return [];
                }

                return $identity->roles;
            },
            'can' => function (int $userId, string $cap) use ($identity): bool {
                if ($userId <= 0 || $userId !== ($identity->wordpressUserId ?? 0)) {
                    return false;
                }

                return in_array($cap, $identity->capabilities, true);
            },
            'groups' => function (int $userId, array $groupIds): bool {
                if ($this->groups === null) {
                    return false;
                }

                return $this->groups->userInGroups($userId, $groupIds);
            },
            'email' => function (int $userId) use ($identity): bool {
                if ($this->emailDomains === null || $userId <= 0) {
                    return false;
                }
                if ($userId !== ($identity->wordpressUserId ?? 0) || $identity->email === '') {
                    return false;
                }

                return $this->emailDomains->domainAllowed($identity->email);
            },
            'authorized' => function (int $userId): bool {
                if ($this->authorizedUsers === null || $userId <= 0) {
                    return false;
                }

                return $this->authorizedUsers->isAuthorized($userId);
            },
        ];
    }

    /**
     * @param array<string, mixed> $tree
     * @return list<AuthorizationRuleResult>
     */
    private function diagnosticLeafResults(
        array $tree,
        AuthorizationIdentity $identity,
        AuthenticationDecision $authentication,
        RequestContext $context,
    ): array {
        $results = [];
        $this->walkPreds($tree, function (string $type, array $params) use (&$results, $identity, $authentication, $context): void {
            $ruleId = AuthorizationRuleId::tryFromPersisted($type);
            if ($ruleId === null) {
                $results[] = new AuthorizationRuleResult(
                    AuthorizationRuleId::AuthzTree,
                    \WPAccessPolicyManager\Domain\Authorization\AuthorizationRuleStatus::Unsupported,
                    false,
                    false,
                    false,
                    AuthorizationReasonCode::AuthorizationRuleUnsupported,
                    AuthorizationRuleResult::assertSafeDiagnostics(['unknown_pred' => $type]),
                );

                return;
            }
            $rule = $this->registry->get($ruleId);
            if ($rule === null) {
                return;
            }
            $results[] = $rule->evaluate(
                new AuthorizationRuleRequirement($ruleId, $params),
                $identity,
                $authentication,
                $context,
            );
        });

        return $results;
    }

    /**
     * @param array<string, mixed> $node
     * @param callable(string, array<string, mixed>): void $visitor
     */
    private function walkPreds(array $node, callable $visitor): void
    {
        $op = (string) ($node['op'] ?? '');
        if ($op === 'pred') {
            $visitor((string) ($node['type'] ?? ''), is_array($node['params'] ?? null) ? $node['params'] : []);

            return;
        }
        foreach ((array) ($node['children'] ?? []) as $child) {
            if (is_array($child)) {
                $this->walkPreds($child, $visitor);
            }
        }
    }

    private function mapServiceReason(string $reason): AuthorizationReasonCode
    {
        return match ($reason) {
            'explicit_deny', 'explicit_deny_user_record' => AuthorizationReasonCode::ExplicitDenyMatched,
            'explicit_allow' => AuthorizationReasonCode::ExplicitAllowMatched,
            'tree_allow' => AuthorizationReasonCode::TreeAllowed,
            'tree_deny' => AuthorizationReasonCode::TreeDenied,
            default => str_contains($reason, 'allow')
                ? AuthorizationReasonCode::AuthorizationAllowed
                : AuthorizationReasonCode::AuthorizationDenied,
        };
    }

    private function mapDecisionReason(string $reason, bool $allowed): DecisionReasonCode
    {
        if (! $allowed) {
            return str_contains($reason, 'explicit_deny')
                ? DecisionReasonCode::ExplicitlyDenied
                : DecisionReasonCode::UserNotAuthorized;
        }

        return match (true) {
            str_contains($reason, 'capability') => DecisionReasonCode::CapabilityAuthorized,
            str_contains($reason, 'explicit_deny') => DecisionReasonCode::ExplicitlyDenied,
            default => DecisionReasonCode::RoleAuthorized,
        };
    }

    /**
     * @param list<AuthorizationRuleResult> $ruleResults
     * @param list<AuthorizationRuleId> $matched
     * @param array<string, mixed> $diagnostics
     * @param list<string> $warnings
     */
    private function allowed(
        AuthorizationReasonCode $authReason,
        DecisionReasonCode $decisionReason,
        string $detail,
        AuthorizationIdentity $identity,
        array $ruleResults,
        array $matched,
        array $diagnostics,
        array $warnings,
    ): AuthorizationDecision {
        return new AuthorizationDecision(
            AuthorizationDecisionStatus::Authorized,
            true,
            false,
            false,
            $authReason,
            $decisionReason,
            $detail,
            $identity,
            $matched,
            [],
            $ruleResults,
            AuthorizationRuleResult::assertSafeDiagnostics($diagnostics),
            $warnings,
        );
    }

    /**
     * @param list<AuthorizationRuleResult> $ruleResults
     * @param list<AuthorizationRuleId> $denied
     * @param array<string, mixed> $diagnostics
     * @param list<string> $warnings
     */
    private function denied(
        AuthorizationReasonCode $authReason,
        DecisionReasonCode $decisionReason,
        string $detail,
        AuthorizationIdentity $identity,
        array $ruleResults,
        bool $explicitlyDenied,
        array $denied,
        array $diagnostics,
        array $warnings,
        bool $defaultDeny = false,
    ): AuthorizationDecision {
        return new AuthorizationDecision(
            AuthorizationDecisionStatus::Denied,
            false,
            $explicitlyDenied,
            $defaultDeny || ! $explicitlyDenied,
            $authReason,
            $decisionReason,
            $detail,
            $identity,
            [],
            $denied,
            $ruleResults,
            AuthorizationRuleResult::assertSafeDiagnostics($diagnostics),
            $warnings,
        );
    }
}
