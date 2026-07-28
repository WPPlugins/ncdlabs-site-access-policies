<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Enterprise;

use WPAccessPolicyManager\Support\FeatureUnavailableException;
use WPAccessPolicyManager\Support\OutboundUrlValidator;

/**
 * Free stub — SIEM forwarding ships in Premium (Enterprise).
 */
class SiemService
{
    public function __construct(
        protected readonly OutboundUrlValidator $urls,
    ) {
    }

    public function forward(array $event): void
    {
        unset($event);
    }

    /** @param list<string> $endpoints */
    public function saveEndpoints(array $endpoints): array
    {
        unset($endpoints);
        throw new FeatureUnavailableException('enterprise', 'siem');
    }
}
