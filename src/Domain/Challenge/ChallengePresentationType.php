<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Challenge;

/**
 * How presentation adapters should emit the challenge (no HTML here).
 */
enum ChallengePresentationType: string
{
    case None = 'none';
    case HtmlChallenge = 'html_challenge';
    case JsonUnauthorized = 'json_unauthorized';
    case HtmlDenied = 'html_denied';
    case RedirectLogin = 'redirect_login';
}
