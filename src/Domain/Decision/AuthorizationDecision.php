<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Decision;

use WPAccessPolicyManager\Domain\Authorization\AuthorizationDecisionStatus;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationIdentity;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationReasonCode;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRuleId;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationRuleResult;

/**
 * Structured authorization evaluation result.
 *
 * @param list<AuthorizationRuleId> $matchedRuleIds
 * @param list<AuthorizationRuleId> $deniedRuleIds
 * @param list<AuthorizationRuleResult> $ruleResults
 * @param array<string, mixed> $diagnostics
 * @param list<string> $warnings
 */
final readonly class AuthorizationDecision
{
    /**
     * @param list<AuthorizationRuleId> $matchedRuleIds
     * @param list<AuthorizationRuleId> $deniedRuleIds
     * @param list<AuthorizationRuleResult> $ruleResults
     * @param array<string, mixed> $diagnostics
     * @param list<string> $warnings
     */
    public function __construct(
        public AuthorizationDecisionStatus $status,
        public bool $authorized,
        public bool $explicitlyDenied,
        public bool $defaultDenyApplied,
        public AuthorizationReasonCode $authorizationReasonCode,
        public DecisionReasonCode $reasonCode,
        public string $detail = '',
        public ?AuthorizationIdentity $identity = null,
        public array $matchedRuleIds = [],
        public array $deniedRuleIds = [],
        public array $ruleResults = [],
        public array $diagnostics = [],
        public array $warnings = [],
    ) {
    }

    public function toResult(): AuthorizationResult
    {
        return new AuthorizationResult(
            $this->authorized,
            $this->reasonCode,
            $this->detail,
            $this,
        );
    }

    public static function notApplicable(): self
    {
        return new self(
            AuthorizationDecisionStatus::NotApplicable,
            true,
            false,
            false,
            AuthorizationReasonCode::NotApplicable,
            DecisionReasonCode::PublicAllow,
            'not_applicable',
            null,
            [],
            [],
            [],
            ['path' => 'not_applicable'],
        );
    }

    public static function unavailable(string $detail = 'authz_unavailable'): self
    {
        return new self(
            AuthorizationDecisionStatus::Error,
            false,
            false,
            true,
            AuthorizationReasonCode::AuthorizationUnavailable,
            DecisionReasonCode::UserNotAuthorized,
            $detail,
            null,
            [],
            [],
            [],
            ['path' => 'unavailable'],
        );
    }
}
