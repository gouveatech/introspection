<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Support;

/**
 * Type-safe reads from plain documents.
 *
 * @internal
 */
final class Values
{
    private function __construct()
    {
    }

    public static function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /** @return array<mixed> */
    public static function array(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /** @return list<array<mixed>> */
    public static function records(mixed $value): array
    {
        $records = [];
        foreach (self::array($value) as $item) {
            if (is_array($item)) {
                $records[] = $item;
            }
        }

        return $records;
    }
}
