<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Authorization;

use WPAccessPolicyManager\Domain\Authentication\AuthenticatedIdentity;
use WPAccessPolicyManager\Domain\Authorization\AuthorizationIdentity;
use WPAccessPolicyManager\Domain\Decision\AuthenticationDecision;
use WPAccessPolicyManager\Domain\Request\RequestContext;

/**
 * Builds AuthorizationIdentity from authentication + request context.
 */
final class AuthorizationIdentityFactory
{
    public function from(
        AuthenticationDecision $authentication,
        RequestContext $context,
    ): AuthorizationIdentity {
        $passwordOk = $context->authentication->passwordChallengeOk
            || in_array('password', $context->authentication->satisfiedMethods, true);
        $passkeyOk = $context->authentication->passkeyChallengeOk
            || in_array('passkey', $context->authentication->satisfiedMethods, true);

        $authIdentity = $authentication->identity;
        if ($authIdentity instanceof AuthenticatedIdentity && $authIdentity->isNamedUser && ($authIdentity->wordpressUserId ?? 0) > 0) {
            return new AuthorizationIdentity(
                AuthorizationIdentity::TYPE_NAMED_USER,
                $authIdentity->wordpressUserId,
                $authIdentity->email !== '' ? $authIdentity->email : $context->user->email,
                $authIdentity->emailDomain !== '' ? $authIdentity->emailDomain : $context->user->emailDomain,
                $context->user->roles,
                $context->user->capabilities,
                $passwordOk,
                $passkeyOk,
                $authIdentity->method->value,
            );
        }

        if ($context->user->isLoggedIn && ($context->user->userId ?? 0) > 0) {
            return new AuthorizationIdentity(
                AuthorizationIdentity::TYPE_NAMED_USER,
                (int) $context->user->userId,
                $context->user->email,
                $context->user->emailDomain,
                $context->user->roles,
                $context->user->capabilities,
                $passwordOk,
                $passkeyOk,
                'wordpress_login',
            );
        }

        if ($authIdentity instanceof AuthenticatedIdentity && $authIdentity->isCredentialPossessionOnly) {
            return new AuthorizationIdentity(
                AuthorizationIdentity::TYPE_CREDENTIAL_POSSESSION,
                null,
                '',
                '',
                [],
                [],
                $passwordOk || $authIdentity->method->value === 'password',
                $passkeyOk || $authIdentity->method->value === 'passkey',
                $authIdentity->method->value,
            );
        }

        if ($passwordOk || $passkeyOk) {
            return new AuthorizationIdentity(
                AuthorizationIdentity::TYPE_CREDENTIAL_POSSESSION,
                null,
                '',
                '',
                [],
                [],
                $passwordOk,
                $passkeyOk,
                $passwordOk ? 'password' : 'passkey',
            );
        }

        return new AuthorizationIdentity(
            AuthorizationIdentity::TYPE_ANONYMOUS,
            null,
            '',
            '',
            [],
            [],
            false,
            false,
            '',
        );
    }
}
