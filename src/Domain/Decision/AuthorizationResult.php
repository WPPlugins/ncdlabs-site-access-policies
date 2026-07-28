<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Decision;

/**
 * Thin compatibility view used by PolicyEvaluationResult.
 * Prefer AuthorizationDecision for new code; `decision` carries structure.
 */
final readonly class AuthorizationResult
{
    public function __construct(
        public bool $allowed,
        public DecisionReasonCode $reasonCode,
        public string $detail = '',
        public ?AuthorizationDecision $decision = null,
    ) {
    }

    public static function allowAll(): self
    {
        return new self(
            true,
            DecisionReasonCode::PublicAllow,
            '',
            AuthorizationDecision::notApplicable(),
        );
    }
}
