<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Infrastructure\Session;

use WPAccessPolicyManager\Application\Session\SessionVerificationPort;
use WPAccessPolicyManager\Domain\Request\RequestContext;
use WPAccessPolicyManager\Session\SessionService;

/**
 * Reads session token from RequestContext cookies and validates via SessionService.
 */
final class WordpressSessionVerificationAdapter implements SessionVerificationPort
{
    public function __construct(
        private readonly SessionService $sessions,
    ) {
    }

    public function isValidForPolicy(RequestContext $context, int $policyId): bool
    {
        $token = $context->cookies[SessionService::COOKIE] ?? '';
        if ($token === '') {
            return false;
        }

        return $this->sessions->validate($token, $policyId);
    }
}
