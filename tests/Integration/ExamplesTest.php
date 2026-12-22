<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Integration;

use GouveaTech\Introspection\Tests\Fixtures\Secrets;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Runs every example as a separate PHP process, the way a developer would. */
final class ExamplesTest extends TestCase
{
    /** @return iterable<string, array{list<string>, int, string}> */
    public static function examples(): iterable
    {
        yield 'application markdown' => [['inspect-application.php'], 0, '# Application snapshot'];
        yield 'application json' => [['inspect-application.php', '--format=json'], 0, '"schema": "gouveatech.introspection.snapshot"'];
        yield 'application context' => [['inspect-application.php', '--format=context'], 0, 'BEGIN UNTRUSTED APPLICATION METADATA'];
        yield 'diff' => [['diff-snapshots.php'], 0, 'POST /customers'];
        yield 'diff json' => [['diff-snapshots.php', '--format=json'], 0, '"type": "added"'];
        yield 'two tenants' => [['two-tenants.php'], 0, 'cross-tenant comparison refused by default'];
        yield 'redaction' => [['redaction.php'], 0, 'absent'];
        yield 'console routes' => [['console.php', 'inspect:routes'], 0, '/customers/{id}'];
        yield 'console schema refused without flag' => [['console.php', 'inspect:schema'], 69, ''];
        yield 'console schema' => [['console.php', 'inspect:schema', '--sensitive', '--format=context'], 0, 'schema.sqlite.schemas'];
        yield 'console help lists the commands' => [['console.php', '--help'], 0, 'inspect:application'];
        yield 'database example without configuration' => [['database-metadata.php'], 64, ''];
    }

    /** @param list<string> $arguments */
    #[DataProvider('examples')]
    public function testExampleRuns(array $arguments, int $expectedCode, string $expectedText): void
    {
        [$code, $stdout, $stderr] = self::runExample($arguments);
        self::assertSame($expectedCode, $code, $stderr . $stdout);
        if ($expectedText !== '') {
            self::assertStringContainsString($expectedText, $stdout);
        }
        foreach (Secrets::ALL as $label => $secret) {
            self::assertStringNotContainsString($secret, $stdout . $stderr, "{$label} leaked from an example.");
        }
        self::assertStringNotContainsString('LEAKED', $stdout);
        self::assertStringNotContainsString('Warning:', $stdout . $stderr);
        self::assertStringNotContainsString('Deprecated:', $stdout . $stderr);
    }

    public function testTheDocumentedAgentContextsMatchFreshOutput(): void
    {
        [$code, $stdout, $stderr] = self::runExample(['../scripts/generate-ai-examples.php', '--check']);
        self::assertSame(0, $code, 'docs/ai/examples is out of date: run php scripts/generate-ai-examples.php' . "\n" . $stderr . $stdout);
    }

    /**
     * @param list<string> $arguments
     * @return array{int, string, string}
     */
    private static function runExample(array $arguments): array
    {
        $examples = dirname(__DIR__, 2) . '/examples/';
        $command = [PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'error_reporting=-1', $examples . $arguments[0], ...array_slice($arguments, 1)];
        $environment = getenv();
        unset($environment['GT_INTROSPECTION_EXAMPLE_DSN'], $environment['GT_INTROSPECTION_EXAMPLE_SCHEMA']);
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $environment);
        self::assertIsResource($process);
        // Read both pipes without blocking each other (a full stderr pipe would stall the child).
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $stdout = '';
        $stderr = '';
        $deadline = microtime(true) + 120;
        while (true) {
            $stdout .= (string) stream_get_contents($pipes[1]);
            $stderr .= (string) stream_get_contents($pipes[2]);
            $status = proc_get_status($process);
            if (!$status['running']) {
                $stdout .= (string) stream_get_contents($pipes[1]);
                $stderr .= (string) stream_get_contents($pipes[2]);
                break;
            }
            if (microtime(true) > $deadline) {
                proc_terminate($process);
                self::fail('The example did not finish in time.');
            }
            usleep(10_000);
        }
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        return [$status['exitcode'], $stdout, $stderr];
    }
}
