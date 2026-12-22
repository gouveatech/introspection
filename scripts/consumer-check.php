<?php

declare(strict_types=1);

/**
 * Installs the committed HEAD as a consumer would, together with the stable GouveaTech packages the examples use,
 * and runs every example from vendor/gouveatech/introspection, with the default and the authoritative class map
 * autoloader. Fails on any unexpected exit code, PHP warning or synthetic secret in the output.
 * Usage: php scripts/consumer-check.php
 */

require __DIR__ . '/support.php';

$root = dirname(__DIR__);
[$work, $app] = installConsumer($root, 'consumer', [
    'gouveatech/console' => '^0.1.1',
    'gouveatech/core' => '^0.1.0',
    'gouveatech/datalayer' => '^0.2.0',
    'gouveatech/events' => '^0.1.0',
    'gouveatech/http' => '^0.1.0',
    'gouveatech/multitenant' => '^0.1.0',
    'gouveatech/mvc' => '^0.1.0',
]);

$installed = $app . '/vendor/gouveatech/introspection';
assertDistributedFiles($installed);

$secrets = ['synthetic-secret-parameter', 'synthetic-password-never-collected', 'synthetic-secret-never-collected', 'tok_synthetic_should_not_leak', 'tok_synthetic_default_value', 'password=synthetic-not-a-secret', 'contato@example.com', 'canary-row@example.invalid', 'CANARY-ROW-DATA-7f3a91'];
$runs = [
    [['inspect-application.php'], 0, '# Application snapshot'],
    [['inspect-application.php', '--format=json'], 0, '"structural_hash"'],
    [['inspect-application.php', '--format=context'], 0, 'END UNTRUSTED APPLICATION METADATA'],
    [['diff-snapshots.php'], 0, 'POST /customers'],
    [['two-tenants.php'], 0, 'cross-tenant comparison refused by default'],
    [['redaction.php'], 0, 'absent'],
    [['console.php', 'inspect:routes'], 0, '/customers/{id}'],
    [['console.php', 'inspect:container', '--format=json'], 0, '"container"'],
    [['console.php', 'inspect:schema'], 69, ''],
    [['console.php', 'inspect:schema', '--sensitive'], 0, 'customers'],
    [['console.php', 'inspect:application', '--format=context'], 0, 'mvc.views'],
    [['database-metadata.php'], 64, ''],
];

foreach (['default' => [], 'authoritative' => ['--classmap-authoritative']] as $mode => $flags) {
    [$code, $out] = runCommand([composerBinary(), 'dump-autoload', '--no-interaction', ...$flags], $app);
    if ($code !== 0) {
        failCheck("dump-autoload ({$mode}) failed", $out);
    }
    foreach ($runs as [$arguments, $expected, $text]) {
        $command = [PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'error_reporting=-1', $installed . '/examples/' . $arguments[0], ...array_slice($arguments, 1)];
        [$code, $out] = runCommand($command, $app);
        $label = implode(' ', $arguments) . " ({$mode} autoloader)";
        if ($code !== $expected) {
            failCheck("{$label}: exit {$code}, expected {$expected}", $out);
        }
        if ($text !== '' && !str_contains($out, $text)) {
            failCheck("{$label}: expected output not found: {$text}", $out);
        }
        foreach (['Warning:', 'Deprecated:', 'Notice:', 'Fatal error', 'LEAKED', ...$secrets] as $forbidden) {
            if (str_contains($out, $forbidden)) {
                failCheck("{$label}: forbidden text in the output: {$forbidden}", $out);
            }
        }
        if (str_contains(str_replace('\\', '/', $out), str_replace('\\', '/', $app))) {
            failCheck("{$label}: an absolute path of the consumer project leaked", $out);
        }
        echo "ok  {$label}\n";
    }
}

removeTree($work);
echo "consumer check passed\n";
