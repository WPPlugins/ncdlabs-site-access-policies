<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Notifications;

use WPAccessPolicyManager\Support\AddonRegistry;
use WPAccessPolicyManager\Support\OutboundUrlValidator;

/**
 * Free: admin email notifications. Webhook channels are Premium.
 */
class NotificationService
{
    public function __construct(
        protected readonly OutboundUrlValidator $urls,
    ) {
    }

    public function notify(string $event, array $context = []): void
    {
        $settings = get_option('wpapm_notifications', []);
        if (! is_array($settings)) {
            $settings = [];
        }

        $email = sanitize_email((string) ($settings['admin_email'] ?? get_option('admin_email')));
        $basicEvents = ['lockout_threshold', 'recovery_used', 'administrator_lockout_risk'];

        if ($email && (in_array($event, $basicEvents, true) || ! empty($settings['email_all']))) {
            $sent = wp_mail(
                $email,
                /* translators: %s: value */
                sprintf(__('[WPAPM] %s', 'ncdlabs-site-access-policies'), $event),
                wp_json_encode($context, JSON_PRETTY_PRINT) ?: $event
            );
            if (! $sent && defined('WP_DEBUG') && WP_DEBUG) {
                error_log('[WPAPM] Notification email could not be sent.');
            }
        }

        $this->dispatchPremiumChannels($event, $context, $settings);
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $context
     */
    protected function dispatchPremiumChannels(string $event, array $context, array $settings): void
    {
        // Free: no outbound webhooks. Premium overrides.
        unset($event, $context, $settings);
    }

    public function settings(): array
    {
        $settings = get_option('wpapm_notifications', []);

        return is_array($settings) ? $settings : [];
    }

    public function saveSettings(array $data): array
    {
        $clean = [];
        if (array_key_exists('admin_email', $data)) {
            $clean['admin_email'] = sanitize_email((string) $data['admin_email']);
        }
        if (array_key_exists('email_all', $data)) {
            $clean['email_all'] = (bool) $data['email_all'];
        }

        if (AddonRegistry::instance()->has('advanced_notifications')) {
            foreach (['webhook_url', 'slack_webhook', 'teams_webhook', 'discord_webhook'] as $key) {
                if (! array_key_exists($key, $data)) {
                    continue;
                }
                $clean[$key] = $this->urls->sanitizeOrEmpty((string) $data[$key]);
            }
        }

        $existing = $this->settings();
        $merged = array_merge($existing, $clean);
        update_option('wpapm_notifications', $merged, false);

        return $merged;
    }
}
