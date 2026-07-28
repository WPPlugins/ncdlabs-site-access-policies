<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Authentication;

use WPAccessPolicyManager\Domain\Authentication\AuthenticatedIdentity;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethod as AuthenticationMethodContract;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethodCapabilities;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethodId;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethodRequirement;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethodResult;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationReasonCode;
use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Passive passkey method evaluation — does not run WebAuthn ceremonies.
 * Assertion remains RestRegistrar + PasskeyService.
 */
final class PasskeyAuthenticationMethod implements AuthenticationMethodContract
{
    public function id(): AuthenticationMethodId
    {
        return AuthenticationMethodId::Passkey;
    }

    public function supports(AuthenticationMethodRequirement $requirement): bool
    {
        return $requirement->methodId === AuthenticationMethodId::Passkey;
    }

    public function evaluate(
        AuthenticationMethodRequirement $requirement,
        RequestContext $context,
    ): AuthenticationMethodResult {
        if ($context->authentication->passkeyChallengeOk
            || in_array(AuthenticationMethodId::Passkey->value, $context->authentication->satisfiedMethods, true)) {
            return AuthenticationMethodResult::satisfied(
                AuthenticationMethodId::Passkey,
                AuthenticationReasonCode::PasskeySessionValid,
                AuthenticatedIdentity::credentialPossession(AuthenticationMethodId::Passkey),
                'context',
                [
                    'passkey_context_satisfied' => true,
                ],
            );
        }

        return AuthenticationMethodResult::challengeRequired(
            AuthenticationMethodId::Passkey,
            AuthenticationReasonCode::PasskeyChallengeRequired,
            [
                'note' => 'Passive evaluation never performs WebAuthn verification',
                'requires_https' => true,
            ],
        );
    }

    public function capabilities(): AuthenticationMethodCapabilities
    {
        return new AuthenticationMethodCapabilities(
            supportsChallenge: true,
            supportsExistingSession: true,
            supportsUserIdentity: false,
            supportsPasswordless: true,
            requiresHttps: true,
            requiresBrowserInteraction: true,
        );
    }
}
