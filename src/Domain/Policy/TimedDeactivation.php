<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Policy;

/**
 * Timed deactivation rules for access policies.
 *
 * Minutes are user-defined; 0 means permanent disable (no re-enable).
 */
final class TimedDeactivation
{
    public const DEFAULT_MINUTES = 5;

    /**
     * @return int Minutes; never negative.
     */
    public static function normalizeMinutes(mixed $value, int $defaultMinutes = self::DEFAULT_MINUTES): int
    {
        if ($value === null || $value === '') {
            return $defaultMinutes;
        }
        if (is_string($value) && preg_match('/^\s*0\s*$/', $value)) {
            return 0;
        }
        if (is_numeric($value)) {
            $minutes = (int) $value;
            if ($minutes < 0) {
                return 0;
            }

            return $minutes;
        }

        return $defaultMinutes;
    }

    /**
     * Compute the absolute re-enable timestamp. Null when permanent (minutes <= 0).
     */
    public static function resolveReenableAt(
        \DateTimeImmutable $now,
        int $minutes
    ): ?string {
        if ($minutes <= 0) {
            return null;
        }

        $when = (clone $now)->modify('+' . $minutes . ' minutes');
        if ($when === false) {
            return null;
        }

        return $when->format('Y-m-d H:i:s');
    }
}
