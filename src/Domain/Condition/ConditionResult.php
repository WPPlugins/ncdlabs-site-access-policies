<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Condition;

/**
 * Structured condition evaluation result. Never a bare boolean.
 *
 * @param array<string, mixed> $diagnostics
 * @param array<string, mixed> $normalized
 * @param list<string> $warnings
 */
final readonly class ConditionResult
{
    /**
     * @param array<string, mixed> $diagnostics
     * @param array<string, mixed> $normalized
     * @param list<string> $warnings
     */
    public function __construct(
        public ConditionOutcome $outcome,
        public ConditionType $type,
        public ConditionReasonCode $reasonCode,
        public bool $matched,
        public array $diagnostics = [],
        public array $normalized = [],
        public array $warnings = [],
    ) {
    }

    /**
     * @param array<string, mixed> $diagnostics
     * @param array<string, mixed> $normalized
     * @param list<string> $warnings
     */
    public static function matched(
        ConditionType $type,
        ConditionReasonCode $reasonCode,
        array $diagnostics = [],
        array $normalized = [],
        array $warnings = [],
    ): self {
        return new self(ConditionOutcome::Match, $type, $reasonCode, true, $diagnostics, $normalized, $warnings);
    }

    /**
     * @param array<string, mixed> $diagnostics
     * @param array<string, mixed> $normalized
     * @param list<string> $warnings
     */
    public static function notMatched(
        ConditionType $type,
        ConditionReasonCode $reasonCode,
        array $diagnostics = [],
        array $normalized = [],
        array $warnings = [],
    ): self {
        return new self(ConditionOutcome::NoMatch, $type, $reasonCode, false, $diagnostics, $normalized, $warnings);
    }

    /**
     * @param array<string, mixed> $diagnostics
     * @param list<string> $warnings
     */
    public static function invalid(
        ConditionType $type,
        string $message,
        ConditionReasonCode $reasonCode = ConditionReasonCode::InvalidCondition,
        array $diagnostics = [],
        array $warnings = [],
    ): self {
        $diagnostics = array_merge(['message' => $message], $diagnostics);

        return new self(
            ConditionOutcome::InvalidConfiguration,
            $type,
            $reasonCode,
            false,
            $diagnostics,
            [],
            $warnings !== [] ? $warnings : [$message],
        );
    }

    /**
     * @param array<string, mixed> $diagnostics
     */
    public static function unsupported(ConditionType $type, array $diagnostics = []): self
    {
        return new self(
            ConditionOutcome::Unsupported,
            $type,
            ConditionReasonCode::UnsupportedCondition,
            false,
            $diagnostics,
        );
    }

    /**
     * @param array<string, mixed> $diagnostics
     */
    public static function skipped(ConditionType $type, array $diagnostics = []): self
    {
        return new self(
            ConditionOutcome::Skipped,
            $type,
            ConditionReasonCode::Skipped,
            false,
            $diagnostics,
        );
    }
}
