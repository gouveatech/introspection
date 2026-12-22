<?php

declare(strict_types=1);

/*
 * Structural metadata of a MySQL or PostgreSQL schema. Point it ONLY at a disposable database that holds synthetic
 * data, with an account that can read the catalog but not the tables (see SECURITY.md):
 *
 *   GT_INTROSPECTION_EXAMPLE_DSN="pgsql:host=127.0.0.1;port=5432;dbname=introspection_demo"
 *   GT_INTROSPECTION_EXAMPLE_USER=introspector GT_INTROSPECTION_EXAMPLE_PASSWORD=... \
 *   GT_INTROSPECTION_EXAMPLE_SCHEMA=public php examples/database-metadata.php [--format=json|context]
 *
 * Without the variables it explains what to set and exits with code 64. It never creates, changes or reads rows.
 */

require __DIR__ . '/bootstrap.php';

use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;
use GouveaTech\Introspection\Collector\Database\SchemaCollector;
use GouveaTech\Introspection\Export\AgentContextExporter;
use GouveaTech\Introspection\Export\JsonExporter;
use GouveaTech\Introspection\Export\MarkdownExporter;
use GouveaTech\Introspection\Introspector;

$dsn = getenv('GT_INTROSPECTION_EXAMPLE_DSN');
$schema = getenv('GT_INTROSPECTION_EXAMPLE_SCHEMA');
if (!is_string($dsn) || $dsn === '' || !is_string($schema) || $schema === '') {
    fwrite(STDERR, "Set GT_INTROSPECTION_EXAMPLE_DSN (mysql:... or pgsql:...), GT_INTROSPECTION_EXAMPLE_SCHEMA and, if needed,\n"
        . "GT_INTROSPECTION_EXAMPLE_USER / GT_INTROSPECTION_EXAMPLE_PASSWORD. Use a disposable database with synthetic data\n"
        . "and a catalog-only account. The SQLite example runs without configuration: php examples/inspect-application.php\n");
    exit(64);
}
if (!str_starts_with($dsn, 'mysql:') && !str_starts_with($dsn, 'pgsql:')) {
    fwrite(STDERR, "This example is for mysql: and pgsql: DSNs.\n");
    exit(64);
}
$user = getenv('GT_INTROSPECTION_EXAMPLE_USER');
$password = getenv('GT_INTROSPECTION_EXAMPLE_PASSWORD');

try {
    $connection = Connection::connect(new ConnectionConfig($dsn, is_string($user) ? $user : null, is_string($password) ? $password : null));
} catch (Throwable $failure) {
    // The DataLayer error may name the host or the account: print only the class.
    fwrite(STDERR, 'Could not connect (' . $failure::class . "). Check the DSN and the account.\n");
    exit(69);
}

$snapshot = (new Introspector([new SchemaCollector($connection, [$schema])]))->snapshot();
echo match (exampleFormat(exampleArguments())) {
    'json' => (new JsonExporter())->snapshot($snapshot),
    'context' => (new AgentContextExporter())->snapshot($snapshot),
    default => (new MarkdownExporter())->snapshot($snapshot),
}, "\n";
exit($snapshot->hasFailures() ? 1 : 0);
