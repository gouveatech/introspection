<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Fixtures;

use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;
use GouveaTech\Introspection\Examples\SyntheticApp\Database\SyntheticSchema;
use PDO;

/** Disposable synthetic SQLite databases for the tests: in memory, or a temporary file opened read-only. */
final class SyntheticDatabase
{
    private function __construct()
    {
    }

    public static function memory(): Connection
    {
        $connection = Connection::connect(new ConnectionConfig('sqlite::memory:'));
        foreach ([...SyntheticSchema::statements('sqlite'), ...SyntheticSchema::canaryRows()] as $statement) {
            $connection->executeStatement($statement);
        }

        return $connection;
    }

    /** Creates the synthetic schema in a new temporary file and returns its path. */
    public static function file(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'gt-introspection-');
        if ($path === false) {
            throw new \RuntimeException('Could not create a temporary file.');
        }
        $writer = Connection::connect(new ConnectionConfig('sqlite:' . $path));
        foreach ([...SyntheticSchema::statements('sqlite'), ...SyntheticSchema::canaryRows()] as $statement) {
            $writer->executeStatement($statement);
        }
        unset($writer);
        gc_collect_cycles();

        return $path;
    }

    /** Opens a SQLite file read-only at the driver level: any write attempt fails inside SQLite itself. */
    public static function readOnly(string $path): Connection
    {
        $flag = defined('Pdo\\Sqlite::ATTR_OPEN_FLAGS') ? constant('Pdo\\Sqlite::ATTR_OPEN_FLAGS') : constant('PDO::SQLITE_ATTR_OPEN_FLAGS');
        $readonly = defined('Pdo\\Sqlite::OPEN_READONLY') ? constant('Pdo\\Sqlite::OPEN_READONLY') : constant('PDO::SQLITE_OPEN_READONLY');
        self::assertInt($flag);
        self::assertInt($readonly);

        return Connection::connect(new ConnectionConfig('sqlite:' . $path, null, null, [$flag => $readonly, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]));
    }

    public static function remove(string $path): void
    {
        gc_collect_cycles();
        for ($attempt = 0; $attempt < 20 && is_file($path); $attempt++) {
            if (@unlink($path)) {
                return;
            }
            usleep(50_000);
        }
    }

    /** @phpstan-assert int $value */
    private static function assertInt(mixed $value): void
    {
        if (!is_int($value)) {
            throw new \LogicException('The SQLite open flag constants are not available.');
        }
    }
}
