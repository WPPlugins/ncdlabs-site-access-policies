<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Feedback;

/**
 * Tracks eligibility for an in-app WordPress.org review request.
 *
 * Shows after 4 distinct UTC calendar-day admin visits and at least one
 * successful setup apply or policy create. Supports a 14-day snooze and forever dismiss.
 */
final class ReviewPromptService
{
    public const OPTION = 'wpapm_review_prompt';

    public const MIN_SESSION_DAYS = 4;

    public const SNOOZE_SECONDS = 14 * DAY_IN_SECONDS;

    public const MAX_SESSION_DAYS = 10;

    public const REVIEW_URL = 'https://wordpress.org/support/plugin/ncdlabs-site-access-policies/reviews/#new-post';

    private const SETUP_PENDING_OPTION = 'wpapm_onboarding';

    /**
     * @return array{
     *   session_days: list<string>,
     *   success: bool,
     *   snoozed_until: string,
     *   dismissed_forever: bool
     * }
     */
    public function state(): array
    {
        $raw = get_option(self::OPTION, []);
        if (! is_array($raw)) {
            $raw = [];
        }

        $sessionDays = [];
        if (isset($raw['session_days']) && is_array($raw['session_days'])) {
            foreach ($raw['session_days'] as $day) {
                if (! is_string($day) || $day === '') {
                    continue;
                }
                $day = sanitize_text_field($day);
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
                    continue;
                }
                $sessionDays[] = $day;
            }
        }

        $sessionDays = array_values(array_unique($sessionDays));
        if (count($sessionDays) > self::MAX_SESSION_DAYS) {
            $sessionDays = array_slice($sessionDays, -self::MAX_SESSION_DAYS);
        }

        return [
            'session_days' => $sessionDays,
            'success' => ! empty($raw['success']),
            'snoozed_until' => isset($raw['snoozed_until']) && is_string($raw['snoozed_until'])
                ? sanitize_text_field($raw['snoozed_until'])
                : '',
            'dismissed_forever' => ! empty($raw['dismissed_forever']),
        ];
    }

    /**
     * Record today's UTC date as a plugin admin visit day (idempotent per day).
     */
    public function recordSession(): void
    {
        $state = $this->state();
        $today = gmdate('Y-m-d');

        if (in_array($today, $state['session_days'], true)) {
            return;
        }

        $state['session_days'][] = $today;
        if (count($state['session_days']) > self::MAX_SESSION_DAYS) {
            $state['session_days'] = array_slice($state['session_days'], -self::MAX_SESSION_DAYS);
        }

        $this->persist($state);
    }

    /**
     * Mark that the site completed a successful setup apply or policy create.
     */
    public function markSuccess(): void
    {
        $state = $this->state();
        if ($state['success']) {
            return;
        }

        $state['success'] = true;
        $this->persist($state);
    }

    public function snooze(): void
    {
        $state = $this->state();
        $state['snoozed_until'] = gmdate('c', time() + self::SNOOZE_SECONDS);
        $this->persist($state);
    }

    public function dismissForever(): void
    {
        $state = $this->state();
        $state['dismissed_forever'] = true;
        $state['snoozed_until'] = '';
        $this->persist($state);
    }

    public function shouldShow(): bool
    {
        $state = $this->state();

        if ($state['dismissed_forever']) {
            return false;
        }

        if ($this->isSetupPending()) {
            return false;
        }

        if (! $state['success']) {
            return false;
        }

        if (count($state['session_days']) < self::MIN_SESSION_DAYS) {
            return false;
        }

        if ($this->isSnoozed($state['snoozed_until'])) {
            return false;
        }

        return true;
    }

    /**
     * @return array{show: bool, reviewUrl: string}
     */
    public function payload(): array
    {
        return [
            'show' => $this->shouldShow(),
            'reviewUrl' => self::REVIEW_URL,
        ];
    }

    private function isSetupPending(): bool
    {
        return (bool) get_option(self::SETUP_PENDING_OPTION, false);
    }

    private function isSnoozed(string $snoozedUntil): bool
    {
        if ($snoozedUntil === '') {
            return false;
        }

        $until = strtotime($snoozedUntil);
        if ($until === false) {
            return false;
        }

        return $until > time();
    }

    /**
     * @param array{
     *   session_days: list<string>,
     *   success: bool,
     *   snoozed_until: string,
     *   dismissed_forever: bool
     * } $state
     */
    private function persist(array $state): void
    {
        update_option(self::OPTION, $state, false);
    }
}
