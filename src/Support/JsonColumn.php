<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Support;

/**
 * Consistent JSON encode/decode for DB column payloads.
 */
final class JsonColumn
{
    public static function encode(mixed $value): string
    {
        $json = wp_json_encode($value);

        return is_string($json) ? $json : '[]';
    }

    /**
     * @return array<mixed>
     */
    public static function decodeArray(?string $json, array $default = []): array
    {
        if ($json === null || $json === '') {
            return $default;
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : $default;
    }
}
