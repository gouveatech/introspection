<?php

declare(strict_types=1);

/*
 * Takes a snapshot of the synthetic application (container, providers, routes, MVC, console, events, PHP metadata
 * and a synthetic SQLite schema) and prints it. Usage: php examples/inspect-application.php [--format=json|context]
 * Exits with 1 if introspection ran any application code (the Probe) or a collector failed.
 */

require __DIR__ . '/bootstrap.php';

use GouveaTech\Introspection\Examples\SyntheticApp\Probe;
use GouveaTech\Introspection\Examples\SyntheticApp\SyntheticApplication;
use GouveaTech\Introspection\Export\AgentContextExporter;
use GouveaTech\Introspection\Export\JsonExporter;
use GouveaTech\Introspection\Export\MarkdownExporter;

$app = new SyntheticApplication();
$snapshot = $app->introspector(exampleSqlite())->snapshot();

echo match (exampleFormat(exampleArguments())) {
    'json' => (new JsonExporter())->snapshot($snapshot),
    'context' => (new AgentContextExporter())->snapshot($snapshot),
    default => (new MarkdownExporter())->snapshot($snapshot),
}, "\n";

if (Probe::events() !== []) {
    fwrite(STDERR, 'Application code ran during introspection: ' . implode(', ', Probe::events()) . "\n");
    exit(1);
}
exit($snapshot->hasFailures() ? 1 : 0);
