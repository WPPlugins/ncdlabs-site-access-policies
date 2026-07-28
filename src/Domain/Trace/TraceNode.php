<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Trace;

/**
 * Nested presentation node (rendering contract — Presentation owns UI).
 *
 * @param list<self> $children
 */
final readonly class TraceNode
{
    /**
     * @param list<self> $children
     */
    public function __construct(
        public TraceEvent $event,
        public array $children = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'event' => $this->event->toArray(),
            'children' => array_map(static fn (self $n): array => $n->toArray(), $this->children),
        ];
    }
}
