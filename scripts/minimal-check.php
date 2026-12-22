<?php

declare(strict_types=1);

/**
 * Proves the integrations stay optional: installs the committed HEAD with nothing but its required dependencies (no
 * GouveaTech package at all) and runs a script that uses the core: a custom collector, the PHP class collector,
 * redaction, limits, every exporter, the diff and the snapshot reader. The examples must explain what to install
 * instead of failing with a fatal error. Usage: php scripts/minimal-check.php
 */

require __DIR__ . '/support.php';

$root = dirname(__DIR__);
[$work, $app] = installConsumer($root, 'minimal', []);

$installed = $app . '/vendor/gouveatech/introspection';
assertDistributedFiles($installed);
foreach (glob($app . '/vendor/*', GLOB_ONLYDIR) ?: [] as $vendor) {
    if (!in_array(basename($vendor), ['composer', 'gouveatech'], true)) {
        failCheck('an unexpected dependency was installed: ' . basename($vendor));
    }
}
foreach (glob($app . '/vendor/gouveatech/*', GLOB_ONLYDIR) ?: [] as $package) {
    if (basename($package) !== 'introspection') {
        failCheck('an optional dependency was installed: gouveatech/' . basename($package));
    }
}

$script = <<<'PHP'
<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use GouveaTech\Introspection\Collector\CollectionContext;
use GouveaTech\Introspection\Collector\CollectorInterface;
use GouveaTech\Introspection\Collector\Php\ClassCollector;
use GouveaTech\Introspection\Diff\SnapshotDiffer;
use GouveaTech\Introspection\Export\AgentContextExporter;
use GouveaTech\Introspection\Export\ArrayExporter;
use GouveaTech\Introspection\Export\JsonExporter;
use GouveaTech\Introspection\Export\MarkdownExporter;
use GouveaTech\Introspection\Introspector;
use GouveaTech\Introspection\Limits;
use GouveaTech\Introspection\Model\Literal;
use GouveaTech\Introspection\Serialization\SnapshotReader;

function check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAILED: {$message}\n");
        exit(1);
    }
}

check(!class_exists('GouveaTech\\Core\\Container\\Container'), 'gouveatech/core must not be installed');

final class SettingsCollector implements CollectorInterface
{
    public function __construct(private readonly string $mode)
    {
    }

    public function id(): string
    {
        return 'settings';
    }

    public function category(): string
    {
        return 'configuration';
    }

    public function collect(CollectionContext $context): mixed
    {
        return ['mode' => $this->mode, 'smtp_password' => new Literal('synthetic-minimal-secret', 'smtp_password'), 'note' => "ok\u{202E}\x1b[31m"];
    }
}

$before = (new Introspector([new SettingsCollector('a'), new ClassCollector([Introspector::class, Limits::class])]))->snapshot();
$after = (new Introspector([new SettingsCollector('b'), new ClassCollector([Introspector::class, Limits::class])]))->snapshot();
check(!$before->hasFailures(), 'the snapshot has failures');
$json = (new JsonExporter())->snapshot($before);
foreach ([$json, (new MarkdownExporter())->snapshot($before), (new AgentContextExporter())->snapshot($before), json_encode((new ArrayExporter())->snapshot($before))] as $output) {
    check(!str_contains((string) $output, 'synthetic-minimal-secret'), 'a literal owned by a sensitive name leaked');
    check(!str_contains((string) $output, "\x1b"), 'a terminal control sequence survived');
    check(!str_contains((string) $output, "\u{202E}"), 'a bidi override survived');
}
check((new SnapshotReader())->fromJson($json)->structuralHash() === $before->structuralHash(), 'the JSON round trip changed the hash');
$diff = (new SnapshotDiffer())->diff($before, $after);
check(!$diff->identical() && count($diff->changes) === 1, 'the diff did not find exactly one change');
echo "minimal install works\n";
PHP;
file_put_contents($app . '/minimal.php', $script);
[$code, $out] = runCommand([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'error_reporting=-1', $app . '/minimal.php'], $app);
if ($code !== 0 || !str_contains($out, 'minimal install works') || str_contains($out, 'Warning:') || str_contains($out, 'Deprecated:')) {
    failCheck('the minimal installation script failed', $out);
}
echo $out;

[$code, $out] = runCommand([PHP_BINARY, $installed . '/examples/inspect-application.php'], $app);
if ($code !== 1 || !str_contains($out, 'composer require gouveatech/') || str_contains($out, 'Fatal error')) {
    failCheck('without the optional packages the examples must explain what to install', $out);
}
echo "examples explain the missing optional packages\n";

removeTree($work);
echo "minimal check passed\n";
