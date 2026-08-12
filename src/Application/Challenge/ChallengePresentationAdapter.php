<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Challenge;

use WPAccessPolicyManager\Domain\Decision\ChallengeDecision;

/**
 * Presentation boundary — emits HTTP/HTML/JSON from a structured ChallengeDecision.
 * Implementations may set headers and exit; Challenge Manager must not.
 */
interface ChallengePresentationAdapter
{
    /**
     * @param array<string, mixed> $presentationPolicy Presentation policy array for ChallengeRenderer
     */
    public function presentHtmlChallenge(ChallengeDecision $decision, array $presentationPolicy): void;

    /**
     * @deprecated Redirect login removed — use presentHtmlChallenge() with method links.
     *
     * @param array<string, mixed> $presentationPolicy
     */
    public function presentWordpressLoginRedirect(ChallengeDecision $decision, array $presentationPolicy): void;

    public function presentJsonUnauthorized(ChallengeDecision $decision): void;

    /**
     * @param array<string, mixed> $appearanceHints
     */
    public function presentDenied(ChallengeDecision $decision, array $appearanceHints = []): void;
}
