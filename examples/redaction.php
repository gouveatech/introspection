<?php

declare(strict_types=1);

/*
 * The central redaction policy on synthetic secrets: container parameter values are never collected, secret-looking
 * strings and literals owned by sensitive names are redacted, and canary rows never appear.
 * Usage: php examples/redaction.php
 */

require __DIR__ . '/bootstrap.php';

use GouveaTech\Introspection\Examples\SyntheticApp\Database\SyntheticSchema;
use GouveaTech\Introspection\Examples\SyntheticApp\SyntheticApplication;
use GouveaTech\Introspection\Export\JsonExporter;

$app = new SyntheticApplication();
$json = (new JsonExporter())->snapshot($app->introspector(exampleSqlite())->snapshot());

$secrets = [
    'container parameter' => 'synthetic-secret-parameter',
    'container instance value' => 'synthetic-password-never-collected',
    'module configuration' => 'synthetic-secret-never-collected',
    'sensitive console default' => 'tok_synthetic_should_not_leak',
    'api_token column default' => 'tok_synthetic_default_value',
    'credential in a default' => 'password=synthetic-not-a-secret',
    'e-mail default' => 'contato@example.com',
    'canary row e-mail' => SyntheticSchema::CANARY_EMAIL,
    'canary row note' => SyntheticSchema::CANARY_NOTE,
];
$leaks = 0;
foreach ($secrets as $label => $secret) {
    $found = str_contains($json, $secret);
    $leaks += $found ? 1 : 0;
    printf("%-28s %s\n", $label, $found ? 'LEAKED' : 'absent');
}
preg_match_all('/"reason": "([a-z_]+)"/', $json, $reasons);
$counts = array_count_values($reasons[1]);
ksort($counts);
echo "\nredaction and unavailability reasons in the export:\n";
foreach ($counts as $reason => $count) {
    printf("  %-60s %d\n", $reason, $count);
}
exit($leaks === 0 ? 0 : 1);
