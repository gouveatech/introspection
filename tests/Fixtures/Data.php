<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Fixtures;

use GouveaTech\Introspection\Model\Marker;
use PHPUnit\Framework\Assert;

/** Typed, asserting access to snapshot data (which is mixed by contract) for the tests. */
final class Data
{
    private function __construct()
    {
    }

    /** The value at $path, asserting that every step is an array holding the key. */
    public static function at(mixed $root, int|string ...$path): mixed
    {
        $trail = '';
        foreach ($path as $key) {
            Assert::assertIsArray($root, "Not an array at '{$trail}'.");
            Assert::assertArrayHasKey($key, $root, "Missing '{$key}' at '{$trail}'.");
            $root = $root[$key];
            $trail .= '.' . $key;
        }

        return $root;
    }

    /** @return array<mixed> */
    public static function arr(mixed $root, int|string ...$path): array
    {
        $value = self::at($root, ...$path);
        Assert::assertIsArray($value);

        return $value;
    }

    public static function str(mixed $root, int|string ...$path): string
    {
        $value = self::at($root, ...$path);
        Assert::assertIsString($value);

        return $value;
    }

    /**
     * The list at $path as rows keyed by their "id".
     *
     * @return array<array-key, array<mixed>>
     */
    public static function byId(mixed $root, int|string ...$path): array
    {
        $rows = [];
        foreach (self::arr($root, ...$path) as $row) {
            Assert::assertIsArray($row);
            Assert::assertArrayHasKey('id', $row);
            $id = $row['id'];
            Assert::assertTrue(is_string($id) || is_int($id));
            $rows[$id] = $row;
        }

        return $rows;
    }

    /**
     * One column of the list at $path.
     *
     * @return list<mixed>
     */
    public static function column(mixed $root, string $column, int|string ...$path): array
    {
        return array_values(array_map(static fn (mixed $row): mixed => self::at($row, $column), self::arr($root, ...$path)));
    }

    /** @return array<string, mixed> the array form of the marker at $path */
    public static function marker(mixed $root, int|string ...$path): array
    {
        $value = self::at($root, ...$path);
        Assert::assertInstanceOf(Marker::class, $value);

        return $value->toArray();
    }

    /**
     * A copy of $root with $value at $path (every intermediate step must already be an array).
     *
     * @param array<mixed> $root
     * @param list<int|string> $path
     * @return array<mixed>
     */
    public static function set(array $root, array $path, mixed $value): array
    {
        $key = array_shift($path);
        if ($key === null) {
            throw new \LogicException('An empty path cannot be set.');
        }
        if ($path === []) {
            $root[$key] = $value;

            return $root;
        }
        $child = $root[$key] ?? null;
        Assert::assertIsArray($child, "Not an array at '{$key}'.");
        $root[$key] = self::set($child, $path, $value);

        return $root;
    }
}
