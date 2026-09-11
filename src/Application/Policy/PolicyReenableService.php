<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Policy;

use DateTimeImmutable;
use WPAccessPolicyManager\Domain\Policy\TimedDeactivation;
use WPAccessPolicyManager\Policy\PolicyRepository;

/**
 * Timed re-enable and permanent disable handling for access policies.
 */
final class PolicyReenableService
{
    public const CRON_HOOK = 'wpapm_process_policy_reenablations';

    public function __construct(
        private readonly PolicyRepository $repository
    ) {
    }

    /**
     * Disable a policy with optional timed re-enable.
     *
     * @param int $policyId
     * @param int $minutes 0 = permanent until manual enable
     * @param string $previousStatus Status that was active when disabled (enabled|observe-only)
     * @return array<string, mixed>|null Updated policy row
     */
    public function disableWithTimer(int $policyId, int $minutes, string $previousStatus = 'enabled'): ?array
    {
        $existing = $this->repository->find($policyId);
        if (! $existing) {
            return null;
        }

        $now = new DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $reenableAt = TimedDeactivation::resolveReenableAt($now, $minutes);
        $reenableStatus = $minutes > 0 ? ($previousStatus !== '' ? $previousStatus : 'enabled') : null;

        $payload = [
            'status' => 'disabled',
            'reenable_at' => $reenableAt,
            'reenable_status' => $reenableStatus,
            'change_notes' => $minutes > 0
                ? sprintf(
                    /* translators: %d: minutes */
                    __('Disabled for %d minutes; will re-enable.', 'ncdlabs-site-access-policies'),
                    $minutes
                )
                : __('Disabled permanently until manually re-enabled.', 'ncdlabs-site-access-policies'),
        ];

        $updated = $this->repository->update($policyId, $payload);
        $this->clearAnyPendingCron($policyId);
        if ($reenableAt !== null) {
            $this->scheduleReenable($policyId, $reenableAt);
        }

        return $updated;
    }

    /**
     * Manually enable a policy and clear any pending timer.
     *
     * @return array<string, mixed>|null Updated policy row
     */
    public function enable(int $policyId, string $targetStatus = 'enabled'): ?array
    {
        $existing = $this->repository->find($policyId);
        if (! $existing) {
            return null;
        }

        if (! in_array($targetStatus, ['enabled', 'observe-only'], true)) {
            $targetStatus = 'enabled';
        }

        $updated = $this->repository->update($policyId, [
            'status' => $targetStatus,
            'reenable_at' => null,
            'reenable_status' => null,
            'change_notes' => __('Enabled from policy list.', 'ncdlabs-site-access-policies'),
        ]);
        $this->clearAnyPendingCron($policyId);

        return $updated;
    }

    /**
     * Re-enable policies whose timer has elapsed. Safe to call repeatedly.
     *
     * @return int Number of policies re-enabled
     */
    public function processDue(\DateTimeImmutable $now): int
    {
        $due = $this->repository->findDueForReenable($now);
        $count = 0;
        foreach ($due as $policy) {
            $id = (int) ($policy['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $targetStatus = (string) ($policy['reenable_status'] ?? 'enabled');
            if (! in_array($targetStatus, ['enabled', 'observe-only'], true)) {
                $targetStatus = 'enabled';
            }
            $updated = $this->repository->update($id, [
                'status' => $targetStatus,
                'reenable_at' => null,
                'reenable_status' => null,
                'change_notes' => __('Re-enabled after timed deactivation.', 'ncdlabs-site-access-policies'),
            ]);
            if ($updated) {
                $this->clearAnyPendingCron($id);
                ++$count;
            }
        }

        return $count;
    }

    /**
     * Resolve the re-enable datetime as a UTC MySQL string or null.
     */
    public function resolveReenableAtUtc(DateTimeImmutable $now, int $minutes): ?string
    {
        return TimedDeactivation::resolveReenableAt($now, $minutes);
    }

    private function scheduleReenable(int $policyId, string $reenableAt): void
    {
        $timestamp = strtotime($reenableAt);
        if ($timestamp === false) {
            return;
        }
        $this->clearAnyPendingCron($policyId);
        wp_schedule_single_event($timestamp, self::CRON_HOOK, [$policyId]);
    }

    private function clearAnyPendingCron(int $policyId): void
    {
        $timestamp = wp_next_scheduled(self::CRON_HOOK, [$policyId]);
        if ($timestamp) {
            wp_unschedule_event($timestamp, self::CRON_HOOK, [$policyId]);
        }
    }
}
