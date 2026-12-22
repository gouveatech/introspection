<?php

declare(strict_types=1);

/**
 * Regenerates docs/ai/examples from the synthetic application with a fixed clock, so the files are reproducible and
 * a test can compare them with fresh output. Usage: php scripts/generate-ai-examples.php [--check]
 * With --check nothing is written; the script exits 1 when a file is out of date.
 */

require dirname(__DIR__) . '/examples/bootstrap.php';

use GouveaTech\Http\Routing\ControllerAction;
use GouveaTech\Introspection\Diff\SnapshotDiffer;
use GouveaTech\Introspection\Examples\SyntheticApp\Http\Controller\CustomerController;
use GouveaTech\Introspection\Examples\SyntheticApp\SyntheticApplication;
use GouveaTech\Introspection\Export\AgentContextExporter;
use GouveaTech\Introspection\Export\JsonExporter;
use GouveaTech\Introspection\Selection;

$clock = static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-22T00:00:00Z');
$app = new SyntheticApplication();
$introspector = $app->introspector(exampleSqlite(), ['main'], clock: $clock);
$context = new AgentContextExporter();

$before = $introspector->snapshot(Selection::categories('routes'));
$app->router->post('/customers', new ControllerAction(CustomerController::class, 'store'))->name('customers.store');
$after = $introspector->snapshot(Selection::categories('routes'));

$files = [
    'application-context.txt' => $context->snapshot((new SyntheticApplication())->introspector(exampleSqlite(), ['main'], clock: $clock)->snapshot()),
    'routes-context.txt' => $context->snapshot($before),
    'services-context.txt' => $context->snapshot($introspector->snapshot(Selection::categories('container', 'providers'))),
    'database-context.txt' => $context->snapshot($introspector->snapshot(Selection::categories('schema'))),
    'diff-context.txt' => $context->diff((new SnapshotDiffer())->diff($before, $after)),
    'routes-snapshot.json' => (new JsonExporter())->snapshot($before) . "\n",
];

$directory = dirname(__DIR__) . '/docs/ai/examples';
$check = in_array('--check', exampleArguments(), true);
$stale = 0;
foreach ($files as $name => $contents) {
    $path = $directory . '/' . $name;
    if ($check) {
        if (!is_file($path) || file_get_contents($path) !== $contents) {
            fwrite(STDERR, "out of date: docs/ai/examples/{$name}\n");
            ++$stale;
        }
        continue;
    }
    if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
        fwrite(STDERR, "Could not create docs/ai/examples\n");
        exit(1);
    }
    file_put_contents($path, $contents);
    echo "wrote docs/ai/examples/{$name}\n";
}
exit($stale === 0 ? 0 : 1);
