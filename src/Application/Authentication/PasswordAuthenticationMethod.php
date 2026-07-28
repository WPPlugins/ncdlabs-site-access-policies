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
 * Passive password method evaluation — does not verify submitted passwords.
 * Submission remains RestRegistrar + PasswordService.
 */
final class PasswordAuthenticationMethod implements AuthenticationMethodContract
{
    public function id(): AuthenticationMethodId
    {
        return AuthenticationMethodId::Password;
    }

    public function supports(AuthenticationMethodRequirement $requirement): bool
    {
        return $requirement->methodId === AuthenticationMethodId::Password;
    }

    public function evaluate(
        AuthenticationMethodRequirement $requirement,
        RequestContext $context,
    ): AuthenticationMethodResult {
        // Partial MFA or prior password challenge OK flags on context (rare on front gate).
        if ($context->authentication->passwordChallengeOk
            || in_array(AuthenticationMethodId::Password->value, $context->authentication->satisfiedMethods, true)) {
            return AuthenticationMethodResult::satisfied(
                AuthenticationMethodId::Password,
                AuthenticationReasonCode::PasswordSessionValid,
                AuthenticatedIdentity::credentialPossession(AuthenticationMethodId::Password),
                'context',
                [
                    'password_context_satisfied' => true,
                    'password_id_configured' => ($requirement->passwordId ?? 0) > 0,
                ],
            );
        }

        return AuthenticationMethodResult::challengeRequired(
            AuthenticationMethodId::Password,
            AuthenticationReasonCode::PasswordChallengeRequired,
            [
                'password_id_configured' => ($requirement->passwordId ?? 0) > 0,
                'note' => 'Passive evaluation never verifies password secrets',
            ],
        );
    }

    public function capabilities(): AuthenticationMethodCapabilities
    {
        return new AuthenticationMethodCapabilities(
            supportsChallenge: true,
            supportsExistingSession: true,
            supportsUserIdentity: false,
            supportsPasswordless: false,
            requiresHttps: false,
            requiresBrowserInteraction: true,
        );
    }
}
