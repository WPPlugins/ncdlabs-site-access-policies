<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Policy;

use WPAccessPolicyManager\Appearance\AppearanceService;
use WPAccessPolicyManager\Auth\AuthModeTracker;
use WPAccessPolicyManager\Support\SafeRedirect;

/**
 * Renders the public authentication challenge UI.
 *
 * Challenge pages exit early with a standalone HTML document. Assets are
 * registered/enqueued via WordPress APIs and printed with wp_print_* so the
 * document never echoes raw <script> / <style> tags.
 */
final class ChallengeRenderer
{
    private const STYLE_HANDLE = 'ncdlabs-sap-challenge';
    private const STYLE_TOKENS_HANDLE = 'ncdlabs-sap-challenge-tokens';
    private const SCRIPT_HANDLE = 'ncdlabs-sap-challenge';

    private static bool $assetsPrepared = false;

    public function __construct(
        private readonly ?AppearanceService $appearance = null,
        private readonly ?SafeRedirect $redirects = null,
        private readonly ?AuthModeTracker $authMode = null,
    ) {
    }

    public function render(array $policy): void
    {
        $methods = $policy['auth_methods'] ?? [];
        $authMode = (string) ($policy['auth_mode'] ?? 'any');
        if ($authMode === 'one') {
            $authMode = 'any';
        }
        $redirects = $this->redirects ?? new SafeRedirect();
        $return = esc_url($redirects->currentRequestUrl());
        status_header(401);
        nocache_headers();

        $passwordAction = esc_url(rest_url('wpapm/v1/auth/password'));
        $passkeyOptionsAction = esc_url(rest_url('wpapm/v1/auth/passkey/options'));
        $passkeyAction = esc_url(rest_url('wpapm/v1/auth/passkey'));
        $recoveryAction = esc_url(rest_url('wpapm/v1/auth/recovery'));
        $nonce = wp_create_nonce('wp_rest');
        $policyId = (int) $policy['id'];

        $config = $this->appearanceConfig($policy);
        $title = (string) ($config['login_title'] ?? __('Protected site', 'ncdlabs-site-access-policies'));
        $welcome = (string) ($config['welcome_text'] ?? __('Authenticate to continue.', 'ncdlabs-site-access-policies'));
        $footer = (string) ($config['footer_text'] ?? '');
        $support = (string) ($config['support_contact'] ?? '');

        $allowPassword = in_array('password', $methods, true) || $methods === [];
        $allowPasskey = in_array('passkey', $methods, true);
        $allowWp = in_array('wordpress_login', $methods, true);
        $allowIdp = in_array('idp', $methods, true) || in_array('oidc', $methods, true) || in_array('saml', $methods, true);
        $allowVerifiedEmail = in_array('verified_email', $methods, true) || in_array('email', $methods, true);

        $tracker = $this->authMode ?? new AuthModeTracker();
        // Sync WordPress login into ALL progress before rendering remaining methods.
        if ($needsAll = ($authMode === 'all' && is_array($methods) && $methods !== [])) {
            try {
                $auth = \WPAccessPolicyManager\wpapm_container()
                    ->get(\WPAccessPolicyManager\Auth\ChallengeAuthenticationService::class);
                $ack = $auth->acknowledgeWordpressLogin($policy);
                if (is_array($ack) && empty($ack['partial']) && ! empty($ack['ok'])) {
                    $redirectTo = $redirects->sanitize($ack['return_url'] ?? $return) ?: $return;
                    wp_safe_redirect($redirectTo);
                    exit;
                }
            } catch (\Throwable) {
                // Fall through to challenge UI.
            }
        }

        $satisfied = $tracker->satisfied($policyId, is_array($methods) ? $methods : []);
        $required = is_array($methods) ? $methods : [];
        $needsAll = $authMode === 'all' && $required !== [];

        // Under ALL, hide methods already recorded so the visitor sees remaining factors.
        if ($needsAll) {
            $allowPassword = $allowPassword && ! in_array('password', $satisfied, true);
            $allowPasskey = $allowPasskey && ! in_array('passkey', $satisfied, true);
            $allowWp = $allowWp && ! in_array('wordpress_login', $satisfied, true);
            $allowIdp = $allowIdp && ! in_array('idp', $satisfied, true)
                && ! in_array('oidc', $satisfied, true)
                && ! in_array('saml', $satisfied, true);
            $allowVerifiedEmail = $allowVerifiedEmail
                && ! in_array('verified_email', $satisfied, true)
                && ! in_array('email', $satisfied, true);
        }

        $this->prepareAssets([
            'policyId' => $policyId,
            'returnUrl' => $return,
            'passwordAction' => $passwordAction,
            'passkeyOptionsAction' => $passkeyOptionsAction,
            'passkeyAction' => $passkeyAction,
            'recoveryAction' => $recoveryAction,
            'nonce' => $nonce,
            'hidePasswordLabel' => __('Hide password', 'ncdlabs-site-access-policies'),
            'showPasswordLabel' => __('Show password', 'ncdlabs-site-access-policies'),
            'authFailed' => __('Authentication failed', 'ncdlabs-site-access-policies'),
            'passkeysUnavailable' => __('Passkeys are not available in this browser.', 'ncdlabs-site-access-policies'),
            'passkeyStartFailed' => __('Unable to start passkey login', 'ncdlabs-site-access-policies'),
            'passkeyCancelled' => __('Passkey ceremony cancelled', 'ncdlabs-site-access-policies'),
            'passkeyFailed' => __('Passkey authentication failed', 'ncdlabs-site-access-policies'),
            'recoveryFailed' => __('Recovery failed', 'ncdlabs-site-access-policies'),
        ]);

        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
        echo '<meta name="robots" content="noindex,nofollow">';
        echo '<title>' . esc_html($title) . '</title>';
        wp_print_styles([self::STYLE_HANDLE]);
        echo '</head><body class="wpapm-challenge"><div class="card" role="main">';
        $pepper = WPAPM_PLUGIN_URL . 'resources/images/pepper/pose-03-confident.png';
        echo '<div class="pepper"><img src="' . esc_url($pepper) . '" width="72" height="72" alt="" aria-hidden="true"></div>';
        echo '<h1>' . esc_html($title) . '</h1>';
        echo '<p>' . esc_html($welcome) . '</p>';
        echo '<p>' . esc_html((string) $policy['name']) . '</p>';

        if ($needsAll) {
            $done = count(array_intersect($satisfied, $required));
            echo '<div class="progress">' . esc_html(sprintf(
                /* translators: 1: completed count, 2: required count */
                __('Multi-factor progress: %1$d / %2$d methods completed.', 'ncdlabs-site-access-policies'),
                $done,
                count($required)
            )) . '</div>';
        }

        echo '<div class="err" id="wpapm-err" role="alert"></div>';

        if ($allowPassword) {
            echo '<form id="wpapm-pw"><label for="pw">' . esc_html__('Password', 'ncdlabs-site-access-policies') . '</label>';
            echo '<div class="wpapm-password-input">';
            echo '<input id="pw" name="password" type="password" autocomplete="current-password" required>';
            echo '<button type="button" class="wpapm-password-input__toggle" id="wpapm-pw-toggle" aria-controls="pw" aria-pressed="false" aria-label="' . esc_attr__('Show password', 'ncdlabs-site-access-policies') . '">';
            echo '<svg class="wpapm-password-input__icon wpapm-password-input__icon--show" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
            echo '<svg class="wpapm-password-input__icon wpapm-password-input__icon--hide" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden><path d="M3 3l18 18"/><path d="M10.7 10.7A3 3 0 0012 15a3 3 0 002.3-1.3"/><path d="M9.9 5.1A11 11 0 0112 5c6.5 0 10 7 10 7a18 18 0 01-4.2 4.8"/><path d="M6.1 6.1C3.8 7.8 2 12 2 12s3.5 7 10 7c1.4 0 2.7-.3 3.9-.7"/></svg>';
            echo '</button></div>';
            echo '<button type="submit">' . esc_html__('Continue', 'ncdlabs-site-access-policies') . '</button></form>';
        }

        if ($allowPasskey) {
            echo '<button type="button" class="secondary" id="wpapm-passkey">' . esc_html__('Sign in with passkey', 'ncdlabs-site-access-policies') . '</button>';
        }

        if ($allowWp) {
            $confirmed = (string) (($policy['behavior']['login_url'] ?? '') ?: '');
            $login = \WPAccessPolicyManager\Support\LoginUrl::buildRedirectUrl($confirmed, $return);
            echo '<div class="alt"><a href="' . esc_url($login) . '">' . esc_html__('Sign in with WordPress', 'ncdlabs-site-access-policies') . '</a></div>';
        }

        if ($allowIdp) {
            $idpUrl = rest_url('wpapm/v1/auth/idp/start') . '?policy_id=' . $policyId . '&return=' . rawurlencode($return);
            echo '<div class="alt"><a href="' . esc_url($idpUrl) . '">' . esc_html__('Sign in with Identity Provider', 'ncdlabs-site-access-policies') . '</a></div>';
        }

        if ($allowVerifiedEmail) {
            $emailAction = esc_url(rest_url('wpapm/v1/auth/email/start'));
            echo '<form method="post" action="' . esc_url($emailAction) . '" class="alt">';
            echo '<input type="hidden" name="policy_id" value="' . esc_attr((string) $policyId) . '">';
            echo '<label for="wpapm-email">' . esc_html__('Work email', 'ncdlabs-site-access-policies') . '</label>';
            echo '<input id="wpapm-email" name="email" type="email" autocomplete="email" required>';
            echo '<button type="submit" class="secondary">' . esc_html__('Send verification link', 'ncdlabs-site-access-policies') . '</button>';
            echo '</form>';
        }

        echo '<details><summary>' . esc_html__('Use a recovery code', 'ncdlabs-site-access-policies') . '</summary>';
        echo '<form id="wpapm-recovery" style="margin-top:12px"><label for="rc">' . esc_html__('Recovery or break-glass code', 'ncdlabs-site-access-policies') . '</label>';
        echo '<input id="rc" name="code" type="text" autocomplete="one-time-code" required>';
        echo '<button type="submit" class="secondary">' . esc_html__('Recover access', 'ncdlabs-site-access-policies') . '</button></form></details>';

        if ($support !== '') {
            echo '<p class="footer">' . esc_html($support) . '</p>';
        }
        echo '<p class="footer">' . esc_html($footer) . '</p>';
        echo '</div>';
        wp_print_scripts([self::SCRIPT_HANDLE]);
        echo '</body></html>';
        exit;
    }

    /**
     * @param array{
     *   policyId:int,
     *   returnUrl:string,
     *   passwordAction:string,
     *   passkeyOptionsAction:string,
     *   passkeyAction:string,
     *   recoveryAction:string,
     *   nonce:string,
     *   hidePasswordLabel:string,
     *   showPasswordLabel:string,
     *   authFailed:string,
     *   passkeysUnavailable:string,
     *   passkeyStartFailed:string,
     *   passkeyCancelled:string,
     *   passkeyFailed:string,
     *   recoveryFailed:string
     * } $data
     */
    private function prepareAssets(array $data): void
    {
        if (self::$assetsPrepared) {
            return;
        }
        self::$assetsPrepared = true;

        $version = defined('WPAPM_VERSION') ? (string) WPAPM_VERSION : '1.0.0';
        $builtCss = WPAPM_PLUGIN_DIR . 'build/challenge.css';
        $builtCssUrl = WPAPM_PLUGIN_URL . 'build/challenge.css';

        if (is_readable($builtCss)) {
            $cssVersion = (string) filemtime($builtCss);
            wp_register_style(self::STYLE_HANDLE, $builtCssUrl, [], $cssVersion);
        } else {
            // Fallback: enqueue static source CSS (no inline styles).
            $tokensPath = WPAPM_PLUGIN_DIR . 'resources/css/tokens/challenge-tokens.css';
            $challengeCssPath = WPAPM_PLUGIN_DIR . 'resources/css/challenge.css';
            $deps = [];
            if (is_readable($tokensPath)) {
                wp_register_style(
                    self::STYLE_TOKENS_HANDLE,
                    WPAPM_PLUGIN_URL . 'resources/css/tokens/challenge-tokens.css',
                    [],
                    (string) filemtime($tokensPath)
                );
                $deps[] = self::STYLE_TOKENS_HANDLE;
            }
            $cssUrl = is_readable($challengeCssPath)
                ? WPAPM_PLUGIN_URL . 'resources/css/challenge.css'
                : false;
            $cssVer = is_readable($challengeCssPath) ? (string) filemtime($challengeCssPath) : $version;
            wp_register_style(self::STYLE_HANDLE, $cssUrl, $deps, $cssVer);
        }
        wp_enqueue_style(self::STYLE_HANDLE);

        $builtJs = WPAPM_PLUGIN_DIR . 'build/challenge.js';
        $builtJsUrl = WPAPM_PLUGIN_URL . 'build/challenge.js';
        $localize = [
            'policyId' => (int) $data['policyId'],
            'returnUrl' => (string) $data['returnUrl'],
            'passwordAction' => (string) $data['passwordAction'],
            'passkeyOptionsAction' => (string) $data['passkeyOptionsAction'],
            'passkeyAction' => (string) $data['passkeyAction'],
            'recoveryAction' => (string) $data['recoveryAction'],
            'nonce' => (string) $data['nonce'],
            'hidePasswordLabel' => (string) $data['hidePasswordLabel'],
            'showPasswordLabel' => (string) $data['showPasswordLabel'],
        ];
        if (is_readable($builtJs)) {
            $jsVersion = (string) filemtime($builtJs);
            wp_register_script(self::SCRIPT_HANDLE, $builtJsUrl, [], $jsVersion, true);
        } else {
            // Fallback when build/challenge.js is missing: static notice script.
            $fallbackJs = WPAPM_PLUGIN_DIR . 'resources/js/challenge/fallback.js';
            $jsUrl = is_readable($fallbackJs)
                ? WPAPM_PLUGIN_URL . 'resources/js/challenge/fallback.js'
                : false;
            $jsVer = is_readable($fallbackJs) ? (string) filemtime($fallbackJs) : $version;
            wp_register_script(self::SCRIPT_HANDLE, $jsUrl, [], $jsVer, true);
        }
        wp_enqueue_script(self::SCRIPT_HANDLE);
        wp_localize_script(self::SCRIPT_HANDLE, 'wpapmChallenge', $localize);
    }

    /** @return array<string, mixed> */
    private function appearanceConfig(array $policy): array
    {
        $defaults = [
            'login_title' => __('Protected site', 'ncdlabs-site-access-policies'),
            'welcome_text' => __('Authenticate to continue.', 'ncdlabs-site-access-policies'),
            'denied_text' => __('You are not authorized to view this resource.', 'ncdlabs-site-access-policies'),
            'support_contact' => '',
            'footer_text' => '',
        ];

        if ($this->appearance === null) {
            return $defaults;
        }

        $profileId = (int) ($policy['behavior']['appearance_profile_id'] ?? 0);
        $profiles = $this->appearance->listProfiles();
        foreach ($profiles as $profile) {
            if ($profileId > 0 && (int) ($profile['id'] ?? 0) === $profileId) {
                return array_merge($defaults, is_array($profile['config'] ?? null) ? $profile['config'] : []);
            }
        }

        $first = $profiles[0]['config'] ?? [];

        return array_merge($defaults, is_array($first) ? $first : []);
    }
}
