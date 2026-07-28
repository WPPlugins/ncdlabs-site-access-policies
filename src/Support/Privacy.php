<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Support;

final class Privacy
{
    public static function registerExporter(array $exporters): array
    {
        $exporters['wpapm'] = [
            'exporter_friendly_name' => __('ncdLabs Site Access Policies', 'ncdlabs-site-access-policies'),
            'callback' => [self::class, 'export'],
        ];

        return $exporters;
    }

    public static function registerEraser(array $erasers): array
    {
        $erasers['wpapm'] = [
            'eraser_friendly_name' => __('ncdLabs Site Access Policies', 'ncdlabs-site-access-policies'),
            'callback' => [self::class, 'erase'],
        ];

        return $erasers;
    }

    public static function export(string $email, int $page = 1): array
    {
        $user = get_user_by('email', $email);
        if (! $user) {
            return ['data' => [], 'done' => true];
        }

        return [
            'data' => [
                [
                    'group_id' => 'wpapm',
                    'group_label' => __('ncdLabs Site Access Policies', 'ncdlabs-site-access-policies'),
                    'item_id' => 'user-' . $user->ID,
                    'data' => [
                        ['name' => 'user_id', 'value' => (string) $user->ID],
                        ['name' => 'email', 'value' => $email],
                    ],
                ],
            ],
            'done' => true,
        ];
    }

    public static function erase(string $email, int $page = 1): array
    {
        return [
            'items_removed' => false,
            'items_retained' => false,
            'messages' => [],
            'done' => true,
        ];
    }
}
