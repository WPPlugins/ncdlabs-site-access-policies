<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Pepper;

/**
 * Maps semantic poses to approved production filenames under resources/images/pepper/.
 * Never generate artwork; never hardcode filenames in UI callers.
 */
final class PepperPoseRegistry
{
    /** @var array<string, string> */
    private const FILES = [
        'welcome' => 'pose-01-wave.png',
        'wizard' => 'pose-13-wizard.png',
        'success' => 'pose-02-thumbs-up.png',
        'celebrating' => 'pose-02-thumbs-up.png',
        'protected' => 'pose-03-confident.png',
        'inspect' => 'pose-04-inspect.png',
        'searching' => 'pose-04-inspect.png',
        'checklist' => 'pose-05-checklist.png',
        'working' => 'pose-06-working.png',
        'waiting' => 'pose-06-working.png',
        'explain' => 'pose-07-idea.png',
        'thinking' => 'pose-07-idea.png',
        'pointing' => 'pose-08-pointing.png',
        'concerned' => 'pose-09-problem.png',
        'warning' => 'pose-09-problem.png',
        'defending' => 'pose-10-fighting.png',
        'standingBy' => 'pose-11-standing-by.png',
        'onTheWay' => 'pose-12-on-the-way.png',
    ];

    public function filename(PepperPoseId|string $pose): string
    {
        $key = $pose instanceof PepperPoseId ? $pose->value : $pose;

        return self::FILES[$key] ?? self::FILES['standingBy'];
    }

    /**
     * @return array<string, string>
     */
    public function all(): array
    {
        return self::FILES;
    }

    public function isApproved(string $filename): bool
    {
        return in_array($filename, self::FILES, true)
            && $filename !== 'pepper-character-sheet.png';
    }
}
