<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Support;

use GouveaTech\Introspection\Exception\InvalidSnapshotException;
use GouveaTech\Introspection\Model\Marker;
use GouveaTech\Introspection\Model\Redacted;
use GouveaTech\Introspection\Model\Truncated;
use GouveaTech\Introspection\Model\Unavailable;

/** Helpers for the normalized metadata tree: scalars, arrays and markers. */
final class Tree
{
    private function __construct()
    {
    }

    /** Refuses anything but scalars, arrays and the three exportable markers (in particular unredacted Literals). */
    public static function assertExportable(mixed $value, int $depth = 0): void
    {
        if ($depth > 256) {
            throw new InvalidSnapshotException('The metadata tree is nested too deeply.');
        }
        if ($value === null || is_bool($value) || is_int($value) || is_string($value)) {
            return;
        }
        if (is_float($value)) {
            if (!is_finite($value)) {
                throw new InvalidSnapshotException('The metadata tree contains a non-finite number.');
            }

            return;
        }
        if ($value instanceof Unavailable || $value instanceof Redacted || $value instanceof Truncated) {
            return;
        }
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                if (is_string($key) && str_starts_with($key, '$') && $key !== '$truncated') {
                    throw new InvalidSnapshotException('Metadata keys starting with "$" are reserved for markers.');
                }
                self::assertExportable($item, $depth + 1);
            }

            return;
        }

        throw new InvalidSnapshotException('The metadata tree contains a value that is not exportable.');
    }

    /** Converts markers to their {"$status": ...} arrays. */
    public static function toPlain(mixed $value): mixed
    {
        if ($value instanceof Marker) {
            return $value->toArray();
        }
        if (is_array($value)) {
            $plain = [];
            foreach ($value as $key => $item) {
                $plain[$key] = self::toPlain($item);
            }

            return $plain;
        }

        return $value;
    }

    /** Deterministic JSON: map keys sorted, lists kept in order, markers expanded. */
    public static function canonicalJson(mixed $value): string
    {
        return json_encode(self::sortMaps(self::toPlain($value)), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    private static function sortMaps(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        $sorted = [];
        foreach ($value as $key => $item) {
            $sorted[$key] = self::sortMaps($item);
        }
        if (!array_is_list($sorted)) {
            ksort($sorted, SORT_STRING);
        }

        return $sorted;
    }
}
