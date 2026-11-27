<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Admin;

use WPAccessPolicyManager\Application\Feedback\DeactivationFeedbackService;

/**
 * Optional feedback modal on Plugins → Deactivate (plugins.php only).
 */
final class DeactivationFeedback
{
    public function enqueue(string $hook): void
    {
        if ($hook !== 'plugins.php') {
            return;
        }

        if (! current_user_can('activate_plugins')) {
            return;
        }

        $assetJs = WPAPM_PLUGIN_DIR . 'build/deactivate-feedback.js';
        $assetCss = WPAPM_PLUGIN_DIR . 'build/deactivate-feedback.css';
        if (! file_exists($assetJs)) {
            return;
        }

        $verJs = (string) filemtime($assetJs);
        $verCss = file_exists($assetCss) ? (string) filemtime($assetCss) : WPAPM_VERSION;

        if (file_exists($assetCss)) {
            wp_enqueue_style(
                'wpapm-deactivate-feedback',
                WPAPM_PLUGIN_URL . 'build/deactivate-feedback.css',
                [],
                $verCss
            );
        }

        wp_enqueue_script(
            'wpapm-deactivate-feedback',
            WPAPM_PLUGIN_URL . 'build/deactivate-feedback.js',
            ['wp-i18n'],
            $verJs,
            true
        );
        wp_set_script_translations(
            'wpapm-deactivate-feedback',
            'ncdlabs-site-access-policies',
            WPAPM_PLUGIN_DIR . 'languages'
        );

        $reasons = [];
        foreach (DeactivationFeedbackService::REASON_KEYS as $key) {
            $reasons[] = [
                'id' => $key,
                'label' => $this->translatedReason($key),
            ];
        }

        wp_localize_script('wpapm-deactivate-feedback', 'wpapmDeactivateFeedback', [
            'restUrl' => esc_url_raw(rest_url('wpapm/v1/deactivate-feedback')),
            'nonce' => wp_create_nonce('wp_rest'),
            'pluginBasename' => WPAPM_PLUGIN_BASENAME,
            'reasons' => $reasons,
            'i18n' => [
                'title' => __('Before you deactivate', 'ncdlabs-site-access-policies'),
                'lead' => __(
                    'If you have a moment, tell us why you are deactivating. Feedback is optional and helps us improve ncdLabs Site Access Policies. Submitting emails your selected reason and comments to ncdLabs through your site’s WordPress mail. You can deactivate without answering.',
                    'ncdlabs-site-access-policies'
                ),
                'reasonLegend' => __('Why are you deactivating?', 'ncdlabs-site-access-policies'),
                'optional' => __('optional', 'ncdlabs-site-access-policies'),
                'detailsLabel' => __('Anything else we should know?', 'ncdlabs-site-access-policies'),
                'detailsPlaceholder' => __('Share details (optional)', 'ncdlabs-site-access-policies'),
                'diagnosticsLabel' => __(
                    'Include plugin, WordPress, and PHP versions with this feedback',
                    'ncdlabs-site-access-policies'
                ),
                'diagnosticsHint' => __(
                    'Unchecked by default. We do not collect your site URL or admin email.',
                    'ncdlabs-site-access-policies'
                ),
                'skip' => __('Skip & deactivate', 'ncdlabs-site-access-policies'),
                'submit' => __('Submit & deactivate', 'ncdlabs-site-access-policies'),
                'close' => __('Close', 'ncdlabs-site-access-policies'),
                'sending' => __('Sending…', 'ncdlabs-site-access-policies'),
            ],
        ]);
    }

    private function translatedReason(string $key): string
    {
        return match ($key) {
            'temporary' => __('Temporary disable / testing', 'ncdlabs-site-access-policies'),
            'too_complicated' => __('Too complicated', 'ncdlabs-site-access-policies'),
            'missing_feature' => __('Missing a feature', 'ncdlabs-site-access-policies'),
            'performance' => __('Performance or conflicts', 'ncdlabs-site-access-policies'),
            'alternative' => __('Switched to an alternative', 'ncdlabs-site-access-policies'),
            'other' => __('Other', 'ncdlabs-site-access-policies'),
            default => $key,
        };
    }
}
