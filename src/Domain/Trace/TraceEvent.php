<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Trace;

/**
 * Immutable leaf/node event within an EvaluationTrace.
 *
 * @param array<string, mixed> $diagnostics Safe-only (already redacted).
 * @param list<self> $children
 */
final readonly class TraceEvent
{
    /**
     * @param array<string, mixed> $diagnostics
     * @param list<self> $children
     */
    public function __construct(
        public string $id,
        public TraceEngine $engine,
        public TraceEventType $type,
        public string $message,
        public float $timestampMs,
        public ?string $parentId = null,
        public ?string $reasonCode = null,
        public ?float $durationMs = null,
        public array $diagnostics = [],
        public array $children = [],
    ) {
    }

    /**
     * @param list<self> $children
     */
    public function withChildren(array $children): self
    {
        return new self(
            $this->id,
            $this->engine,
            $this->type,
            $this->message,
            $this->timestampMs,
            $this->parentId,
            $this->reasonCode,
            $this->durationMs,
            $this->diagnostics,
            $children,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'engine' => $this->engine->value,
            'type' => $this->type->value,
            'message' => $this->message,
            'timestamp_ms' => $this->timestampMs,
            'parent_id' => $this->parentId,
            'reason_code' => $this->reasonCode,
            'duration_ms' => $this->durationMs,
            'diagnostics' => $this->diagnostics,
            'children' => array_map(static fn (self $c): array => $c->toArray(), $this->children),
        ];
    }
}
