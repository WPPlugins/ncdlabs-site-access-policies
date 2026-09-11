<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Feedback;

use WPAccessPolicyManager\Support\TransientRateLimiter;

/**
 * Optional deactivation survey — emails feedback to ncdLabs when the admin chooses to share.
 */
final class DeactivationFeedbackService
{
    public const RECIPIENT = 'feedback+siteaccesspolicies@ncdlabs.com';

    public const MAX_DETAILS_LENGTH = 2000;

    private const RATE_LIMIT_MAX = 5;

    private const RATE_LIMIT_WINDOW = 3600;

    /** @var list<string> */
    public const REASON_KEYS = [
        'temporary',
        'too_complicated',
        'missing_feature',
        'performance',
        'alternative',
        'other',
    ];

    /**
     * @param callable(string, string, string, string=): bool|null $mailer
     */
    public function __construct(
        private readonly TransientRateLimiter $limiter = new TransientRateLimiter(),
        private $mailer = null,
    ) {
    }

    /**
     * Reason key => English label for product email (UI uses translated strings separately).
     *
     * @return array<string, string>
     */
    public static function reasonLabels(): array
    {
        return [
            'temporary' => 'Temporary disable / testing',
            'too_complicated' => 'Too complicated',
            'missing_feature' => 'Missing a feature',
            'performance' => 'Performance or conflicts',
            'alternative' => 'Switched to an alternative',
            'other' => 'Other',
        ];
    }

    public function isValidReason(string $reason): bool
    {
        return $reason === '' || in_array($reason, self::REASON_KEYS, true);
    }

    /**
     * @return array{sent: bool, skipped: bool, code: string, message: string}
     */
    public function submit(string $reason, string $details, bool $includeDiagnostics, int $userId = 0): array
    {
        $reason = sanitize_key($reason);
        $details = sanitize_textarea_field($details);
        if (strlen($details) > self::MAX_DETAILS_LENGTH) {
            $details = substr($details, 0, self::MAX_DETAILS_LENGTH);
        }

        if (! $this->isValidReason($reason)) {
            return [
                'sent' => false,
                'skipped' => false,
                'code' => 'invalid_reason',
                'message' => __('Invalid feedback reason.', 'ncdlabs-site-access-policies'),
            ];
        }

        if ($reason === '' && $details === '' && ! $includeDiagnostics) {
            return [
                'sent' => false,
                'skipped' => true,
                'code' => 'empty',
                'message' => __('No feedback provided.', 'ncdlabs-site-access-policies'),
            ];
        }

        $uid = $userId > 0 ? $userId : get_current_user_id();
        $rateKey = 'wpapm_deact_fb_' . $uid;
        if ($this->limiter->isLimited($rateKey, self::RATE_LIMIT_MAX)) {
            return [
                'sent' => false,
                'skipped' => false,
                'code' => 'rate_limited',
                'message' => __('Too many feedback submissions. Please try again later.', 'ncdlabs-site-access-policies'),
            ];
        }

        $body = $this->buildBody($reason, $details, $includeDiagnostics);
        $subject = sprintf(
            '[Site Access Policies] Deactivation feedback (%s)',
            $reason !== '' ? $reason : 'unspecified'
        );

        $mailer = $this->mailer ?? static function (string $to, string $subj, string $message): bool {
            return wp_mail($to, $subj, $message);
        };

        $sent = (bool) $mailer(self::RECIPIENT, $subject, $body);
        $this->limiter->hit($rateKey, self::RATE_LIMIT_WINDOW);

        return [
            'sent' => $sent,
            'skipped' => false,
            'code' => $sent ? 'sent' : 'mail_failed',
            'message' => $sent
                ? __('Thank you for your feedback.', 'ncdlabs-site-access-policies')
                : __('Could not send feedback. You can still deactivate.', 'ncdlabs-site-access-policies'),
        ];
    }

    public function buildBody(string $reason, string $details, bool $includeDiagnostics): string
    {
        $labels = self::reasonLabels();
        $lines = [
            'ncdLabs Site Access Policies — deactivation feedback',
            '',
            'Reason: ' . ($reason !== '' ? ($labels[$reason] ?? $reason) . " ({$reason})" : '(not selected)'),
            '',
            'Details:',
            $details !== '' ? $details : '(none)',
        ];

        if ($includeDiagnostics) {
            $lines[] = '';
            $lines[] = 'Diagnostics (user opted in):';
            $lines[] = 'Plugin version: ' . (defined('WPAPM_VERSION') ? WPAPM_VERSION : 'unknown');
            $lines[] = 'WordPress version: ' . (function_exists('get_bloginfo') ? (string) get_bloginfo('version') : 'unknown');
            $lines[] = 'PHP version: ' . PHP_VERSION;
        } else {
            $lines[] = '';
            $lines[] = 'Diagnostics: not included (privacy default).';
        }

        return implode("\n", $lines);
    }
}
