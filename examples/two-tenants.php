<?php

declare(strict_types=1);

/*
 * Snapshots bound to two synthetic tenants. Comparing them is refused unless the caller authorizes it explicitly.
 * Usage: php examples/two-tenants.php
 */

require __DIR__ . '/bootstrap.php';

use GouveaTech\Introspection\Diff\SnapshotDiffer;
use GouveaTech\Introspection\Exception\CrossTenantSnapshotException;
use GouveaTech\Introspection\Examples\SyntheticApp\SyntheticApplication;
use GouveaTech\Introspection\Selection;

$app = new SyntheticApplication();
$introspector = $app->introspector();
$alpha = $app->asTenant('tenant-alpha', static fn () => $introspector->snapshot(Selection::categories('routes')));
$beta = $app->asTenant('tenant-beta', static fn () => $introspector->snapshot(Selection::categories('routes')));

echo 'alpha snapshot tenant: ', $alpha->context->tenant, "\n";
echo 'beta snapshot tenant:  ', $beta->context->tenant, "\n";
echo 'outside any tenant:    ', var_export($introspector->snapshot(Selection::categories('routes'))->context->tenant, true), "\n";

try {
    (new SnapshotDiffer())->diff($alpha, $beta);
    echo "UNEXPECTED: cross-tenant comparison was allowed\n";
    exit(1);
} catch (CrossTenantSnapshotException) {
    echo "cross-tenant comparison refused by default\n";
}
$diff = (new SnapshotDiffer())->diff($alpha, $beta, allowCrossTenant: true);
echo 'explicitly authorized comparison: ', $diff->identical() ? 'same structure' : 'different structure', ' (', count($diff->changes), " changes)\n";
