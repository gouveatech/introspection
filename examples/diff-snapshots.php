<?php

declare(strict_types=1);

/*
 * Structural comparison: snapshot the routes, register one more route, snapshot again and print what changed.
 * Usage: php examples/diff-snapshots.php [--format=json|context]
 */

require __DIR__ . '/bootstrap.php';

use GouveaTech\Http\Routing\ControllerAction;
use GouveaTech\Introspection\Diff\SnapshotDiffer;
use GouveaTech\Introspection\Examples\SyntheticApp\Http\Controller\CustomerController;
use GouveaTech\Introspection\Examples\SyntheticApp\SyntheticApplication;
use GouveaTech\Introspection\Export\AgentContextExporter;
use GouveaTech\Introspection\Export\JsonExporter;
use GouveaTech\Introspection\Export\MarkdownExporter;
use GouveaTech\Introspection\Selection;

$app = new SyntheticApplication();
$introspector = $app->introspector();
$before = $introspector->snapshot(Selection::categories('routes'));
$app->router->post('/customers', new ControllerAction(CustomerController::class, 'store'))->name('customers.store');
$after = $introspector->snapshot(Selection::categories('routes'));
$diff = (new SnapshotDiffer())->diff($before, $after);

echo match (exampleFormat(exampleArguments())) {
    'json' => (new JsonExporter())->diff($diff),
    'context' => (new AgentContextExporter())->diff($diff),
    default => (new MarkdownExporter())->diff($diff),
}, "\n";
