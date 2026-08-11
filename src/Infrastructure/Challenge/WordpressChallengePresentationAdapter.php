<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Infrastructure\Challenge;

use WPAccessPolicyManager\Application\Challenge\ChallengePresentationAdapter;
use WPAccessPolicyManager\Domain\Decision\ChallengeDecision;
use WPAccessPolicyManager\Policy\ChallengeRenderer;
use WPAccessPolicyManager\Support\SafeRedirect;

/**
 * WordPress presentation adapter: HTML challenge via ChallengeRenderer, JSON/deny helpers.
 * Keeps rendering out of Domain / Challenge Manager.
 */
final class WordpressChallengePresentationAdapter implements ChallengePresentationAdapter
{
    public function __construct(
        private readonly ChallengeRenderer $renderer,
        private readonly ?SafeRedirect $redirects = null,
    ) {
    }

    public function presentHtmlChallenge(ChallengeDecision $decision, array $presentationPolicy): void
    {
        // Strategy is already chosen on $decision; HTML still reads auth_methods from the presentation array.
        unset($decision);
        $this->renderer->render($presentationPolicy);
    }

    public function presentWordpressLoginRedirect(ChallengeDecision $decision, array $presentationPolicy): void
    {
        $redirects = $this->redirects ?? new SafeRedirect();
        $return = $redirects->currentRequestUrl();
        $confirmed = (string) (($presentationPolicy['behavior']['login_url'] ?? '') ?: '');
        $login = \WPAccessPolicyManager\Support\LoginUrl::buildRedirectUrl($confirmed, $return);
        if (! headers_sent()) {
            // Login redirects are always temporary navigations (never 401).
            status_header(302);
            if ($decision->noCache && function_exists('nocache_headers')) {
                nocache_headers();
            }
        }
        wp_safe_redirect($login, 302);
        exit;
    }

    public function presentJsonUnauthorized(ChallengeDecision $decision): void
    {
        if (! headers_sent()) {
            status_header($decision->httpStatus > 0 ? $decision->httpStatus : 401);
            if ($decision->noCache && function_exists('nocache_headers')) {
                nocache_headers();
            }
            header('Content-Type: application/json; charset=utf-8');
        }
        echo wp_json_encode([
            'code' => 'wpapm_forbidden',
            'message' => __('Authentication required.', 'ncdlabs-site-access-policies'),
            'challenge_type' => $decision->type->value,
            'strategy' => $decision->strategyId->value,
        ]);
        exit;
    }

    public function presentDenied(ChallengeDecision $decision, array $appearanceHints = []): void
    {
        if (! headers_sent()) {
            status_header($decision->httpStatus > 0 ? $decision->httpStatus : 403);
            if ($decision->noCache && function_exists('nocache_headers')) {
                nocache_headers();
            }
        }
        $message = (string) ($appearanceHints['denied_text'] ?? '');
        if ($message === '') {
            $message = __('You are not authorized to access this resource.', 'ncdlabs-site-access-policies');
        }
        $status = absint($decision->httpStatus > 0 ? $decision->httpStatus : 403);
        if (function_exists('wp_die')) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTTP status for wp_die, not HTML body.
            wp_die(esc_html($message), '', ['response' => $status]);
        }
        echo esc_html($message);
        exit;
    }
}
