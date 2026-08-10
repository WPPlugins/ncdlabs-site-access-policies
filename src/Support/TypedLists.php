<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Support;

/**
 * Coerce mixed list payloads into typed unique lists.
 */
final class TypedLists
{
    /**
     * @return list<int>
     */
    public static function positiveInts(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        $out = [];
        foreach ($values as $value) {
            $id = (int) $value;
            if ($id > 0) {
                $out[] = $id;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * @return list<string>
     */
    public static function nonEmptyStrings(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        $out = [];
        foreach ($values as $value) {
            $str = trim((string) $value);
            if ($str !== '') {
                $out[] = $str;
            }
        }

        return array_values(array_unique($out));
    }
}
