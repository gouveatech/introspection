<?php

declare(strict_types=1);

/*
 * Shared bootstrap of the examples. Works from a clone (vendor/ beside examples/) and from a Composer consumer, where
 * this package lives in vendor/gouveatech/introspection and the autoloader is three levels up. The synthetic
 * application has its own PSR-4 loader so it runs from vendor/ without autoload-dev.
 */

use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;
use GouveaTech\Introspection\Examples\SyntheticApp\Database\SyntheticSchema;

$autoloaders = [dirname(__DIR__) . '/vendor/autoload.php', dirname(__DIR__, 3) . '/autoload.php'];
$loaded = false;
foreach ($autoloaders as $autoloader) {
    if (is_file($autoloader)) {
        require_once $autoloader;
        $loaded = true;
        break;
    }
}
if (!$loaded) {
    fwrite(STDERR, "Composer's autoloader was not found. Run composer install first.\n");
    exit(1);
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'GouveaTech\\Introspection\\Examples\\SyntheticApp\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/synthetic-app/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

foreach (['GouveaTech\\Core\\Container\\Container' => 'gouveatech/core', 'GouveaTech\\Http\\Routing\\Router' => 'gouveatech/http', 'GouveaTech\\Mvc\\View\\MvcConfiguration' => 'gouveatech/mvc', 'GouveaTech\\Console\\CommandRegistry' => 'gouveatech/console', 'GouveaTech\\Events\\ListenerRegistry' => 'gouveatech/events', 'GouveaTech\\Multitenant\\TenantScope' => 'gouveatech/multitenant', 'GouveaTech\\DataLayer\\Connection' => 'gouveatech/datalayer'] as $class => $package) {
    if (!class_exists($class)) {
        fwrite(STDERR, "The examples need {$package}: composer require {$package}\n");
        exit(1);
    }
}

/** A synthetic SQLite database in memory with the example schema and canary rows. */
function exampleSqlite(): ?Connection
{
    if (!extension_loaded('pdo_sqlite')) {
        fwrite(STDERR, "pdo_sqlite is not loaded: the schema section is skipped in this example.\n");

        return null;
    }
    $connection = Connection::connect(new ConnectionConfig('sqlite::memory:'));
    foreach ([...SyntheticSchema::statements('sqlite'), ...SyntheticSchema::canaryRows()] as $statement) {
        $connection->executeStatement($statement);
    }

    return $connection;
}

/**
 * The process arguments, or none (the examples are command-line scripts).
 *
 * @return list<string>
 */
function exampleArguments(): array
{
    $argv = $_SERVER['argv'] ?? [];

    return is_array($argv) ? array_values(array_filter($argv, 'is_string')) : [];
}

/**
 * Reads --format=markdown|json|context from the process arguments.
 *
 * @param list<string> $argv
 */
function exampleFormat(array $argv): string
{
    foreach ($argv as $argument) {
        if (str_starts_with($argument, '--format=')) {
            return substr($argument, 9);
        }
    }

    return 'markdown';
}
