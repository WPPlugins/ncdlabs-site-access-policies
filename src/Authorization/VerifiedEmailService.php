<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Authorization;

use WPAccessPolicyManager\Support\FeatureUnavailableException;

/**
 * Free stub — verified-email flow ships in the Premium companion plugin.
 */
class VerifiedEmailService
{
    public function requestVerification(string $email, int $policyId): array
    {
        unset($email, $policyId);
        throw new FeatureUnavailableException('pro', 'verified_email');
    }

    /** @return array{email:string,policy_id:int}|null */
    public function confirm(string $token): ?array
    {
        unset($token);

        return null;
    }

    public function complete(string $token): array
    {
        unset($token);
        throw new FeatureUnavailableException('pro', 'verified_email');
    }
}
