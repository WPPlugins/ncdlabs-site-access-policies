<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Authentication;

use WPAccessPolicyManager\Domain\Authentication\AuthenticatedIdentity;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethodCapabilities;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethodId;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethodRequirement;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethodResult;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationMethod as AuthenticationMethodContract;
use WPAccessPolicyManager\Domain\Authentication\AuthenticationReasonCode;
use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Passive WordPress-login satisfaction from RequestContext only (no WP globals).
 */
final class WordpressLoginAuthenticationMethod implements AuthenticationMethodContract
{
    public function id(): AuthenticationMethodId
    {
        return AuthenticationMethodId::WordpressLogin;
    }

    public function supports(AuthenticationMethodRequirement $requirement): bool
    {
        return $requirement->methodId === AuthenticationMethodId::WordpressLogin;
    }

    public function evaluate(
        AuthenticationMethodRequirement $requirement,
        RequestContext $context,
    ): AuthenticationMethodResult {
        if ($context->user->isLoggedIn && ($context->user->userId ?? 0) > 0) {
            $identity = AuthenticatedIdentity::wordpressUser(
                (int) $context->user->userId,
                $context->user->email,
                $context->user->emailDomain,
            );

            return AuthenticationMethodResult::satisfied(
                AuthenticationMethodId::WordpressLogin,
                AuthenticationReasonCode::WordpressUserAuthenticated,
                $identity,
                'wordpress',
                [
                    'wordpress_logged_in' => true,
                    'user_id_present' => true,
                    'roles_count' => count($context->user->roles),
                ],
            );
        }

        return AuthenticationMethodResult::challengeRequired(
            AuthenticationMethodId::WordpressLogin,
            AuthenticationReasonCode::WordpressLoginRequired,
            [
                'wordpress_logged_in' => false,
            ],
        );
    }

    public function capabilities(): AuthenticationMethodCapabilities
    {
        return new AuthenticationMethodCapabilities(
            supportsChallenge: true,
            supportsExistingSession: true,
            supportsUserIdentity: true,
            supportsPasswordless: false,
            requiresHttps: false,
            requiresBrowserInteraction: false,
        );
    }
}
