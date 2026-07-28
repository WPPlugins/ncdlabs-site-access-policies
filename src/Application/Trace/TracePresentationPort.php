<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Trace;

/**
 * Presentation-facing contracts for PePper and diagnostics UIs.
 * Engines must not depend on these; only Application/Presentation adapters.
 */
interface TracePresentationPort
{
    /**
     * @return array{pose: string, caption: string}
     */
    public function pepperForOutcome(?string $outcome): array;
}
