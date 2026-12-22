<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Integration;

use GouveaTech\Console\Application;
use GouveaTech\Console\BufferedOutput;
use GouveaTech\Console\CommandRegistry;
use GouveaTech\Core\Container\Lifetime;
use GouveaTech\Introspection\Console\CommandsConfiguration;
use GouveaTech\Introspection\Console\IntrospectionCommands;
use GouveaTech\Introspection\Examples\SyntheticApp\Probe;
use GouveaTech\Introspection\Examples\SyntheticApp\Service\InvoiceNumberer;
use GouveaTech\Introspection\Examples\SyntheticApp\SyntheticApplication;
use GouveaTech\Introspection\Exception\InvalidConfigurationException;
use GouveaTech\Introspection\Export\JsonExporter;
use GouveaTech\Introspection\Tests\Fixtures\Data;
use GouveaTech\Introspection\Tests\Fixtures\Secrets;
use GouveaTech\Introspection\Tests\Fixtures\SyntheticDatabase;
use PHPUnit\Framework\TestCase;

/** The inspect:* commands through the real gouveatech/console Application. */
final class ConsoleCommandsTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        Probe::reset();
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    public function testCommandsAreRegisteredWithTheConsoleSyntax(): void
    {
        $registry = new CommandRegistry();
        IntrospectionCommands::register($registry, new CommandsConfiguration((new SyntheticApplication())->introspector(), 'development'));
        $names = array_map(static fn ($definition): string => $definition->name, $registry->definitions());
        sort($names);
        self::assertSame(['inspect:application', 'inspect:container', 'inspect:diff', 'inspect:routes', 'inspect:schema'], $names);
    }

    public function testInspectRoutesInEveryFormat(): void
    {
        foreach (['markdown' => '# ', 'json' => '{', 'context' => 'GouveaTech application context'] as $format => $start) {
            [$code, $stdout, $stderr] = $this->console(['inspect:routes', '--format=' . $format]);
            self::assertSame(0, $code, $stderr);
            self::assertStringStartsWith($start, $stdout);
            self::assertStringContainsString('/customers', $stdout);
        }
        [, $json] = $this->console(['inspect:routes', '--format=json']);
        $document = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(['routes.http'], Data::column($document, 'id', 'sections'));
        self::assertSame([], Probe::events());
    }

    public function testInspectContainerSelectsItsCategoriesAndRefusesForeignCollectors(): void
    {
        [$code, $json] = $this->console(['inspect:container', '--format=json']);
        self::assertSame(0, $code);
        $document = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(['container', 'providers'], Data::column($document, 'id', 'sections'));

        [$code, , $stderr] = $this->console(['inspect:container', '--collector=routes.http']);
        self::assertSame(64, $code);
        self::assertStringContainsString('not part of inspect:container', $stderr);

        [$code] = $this->console(['inspect:routes', '--format=yaml']);
        self::assertSame(64, $code);
    }

    public function testSchemaIntrospectionNeedsConfigurationAndAFlag(): void
    {
        [$code, , $stderr] = $this->console(['inspect:schema'], allowSensitive: true);
        self::assertSame(69, $code);
        self::assertStringContainsString('--sensitive', $stderr);

        [$code, , $stderr] = $this->console(['inspect:schema', '--sensitive'], allowSensitive: false);
        self::assertSame(69, $code);
        self::assertStringContainsString('not enabled', $stderr);

        [$code, $stdout] = $this->console(['inspect:schema', '--sensitive', '--format=json'], allowSensitive: true);
        self::assertSame(0, $code);
        self::assertStringContainsString('"schema.sqlite"', $stdout);
    }

    public function testInspectApplicationExcludesSensitiveCategoriesByDefault(): void
    {
        [$code, $stdout, $stderr] = $this->console(['inspect:application', '--format=json'], allowSensitive: true);
        self::assertSame(0, $code);
        self::assertStringNotContainsString('"schema.sqlite"', $stdout);
        self::assertStringContainsString('were excluded', $stderr);

        [$code, $stdout] = $this->console(['inspect:application', '--format=json', '--sensitive'], allowSensitive: true);
        self::assertSame(0, $code);
        self::assertStringContainsString('"schema.sqlite"', $stdout);
        foreach (Secrets::ALL as $label => $secret) {
            self::assertStringNotContainsString($secret, $stdout, $label . ' leaked through the console.');
        }
        self::assertSame([], Probe::events());
    }

    public function testRefusesToRunInProductionUnlessExplicitlyAllowed(): void
    {
        foreach (['inspect:routes', 'inspect:application', 'inspect:diff a.json b.json'] as $command) {
            [$code, $stdout, $stderr] = $this->console(explode(' ', $command), environment: 'production');
            self::assertSame(69, $code, $command);
            self::assertSame('', $stdout);
            self::assertStringContainsString('disabled in production', $stderr);
        }
        [$code] = $this->console(['inspect:routes'], environment: 'production', allowInProduction: true);
        self::assertSame(0, $code);
    }

    public function testDiffComparesTwoSnapshotFiles(): void
    {
        $app = new SyntheticApplication();
        $before = $this->write((new JsonExporter())->snapshot($app->introspector()->snapshot()));
        $app->container->bind(InvoiceNumberer::class . '.yearly', InvoiceNumberer::class, Lifetime::TRANSIENT, ['prefix' => 'YEAR']);
        $after = $this->write((new JsonExporter())->snapshot($app->introspector()->snapshot()));

        [$code, $json, $stderr] = $this->console(['inspect:diff', $before, $after, '--format=json']);
        self::assertSame(0, $code, $stderr);
        $diff = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($diff);
        self::assertFalse($diff['identical']);
        $changes = array_map(static fn (mixed $change): string => Data::str($change, 'section') . ' ' . Data::str($change, 'type') . ' ' . Data::str($change, 'path'), Data::arr($diff, 'changes'));
        self::assertContains('container changed data.service_count', $changes);
        self::assertContains('container added data.services[' . InvoiceNumberer::class . '.yearly]', $changes);
        self::assertStringNotContainsString('YEAR"', $json, 'Parameter values are never collected.');

        [$code, $markdown] = $this->console(['inspect:diff', $before, $before]);
        self::assertSame(0, $code);
        self::assertStringContainsString('identical', strtolower($markdown));
    }

    public function testDiffRefusesInvalidOrTamperedSnapshots(): void
    {
        $app = new SyntheticApplication();
        $valid = (new JsonExporter())->snapshot($app->introspector()->snapshot());
        $good = $this->write($valid);
        $tampered = $this->write(str_replace('"route_count": 4', '"route_count": 5', $valid));
        self::assertNotSame($valid, file_get_contents($tampered));

        foreach ([$tampered, $this->write('{"not":"a snapshot"}'), $this->write('not json'), sys_get_temp_dir() . '/gt-introspection-missing.json'] as $bad) {
            [$code, $stdout, $stderr] = $this->console(['inspect:diff', $good, $bad]);
            self::assertSame(65, $code, $stderr);
            self::assertSame('', $stdout);
            self::assertStringNotContainsString(sys_get_temp_dir(), $stderr, 'Error messages must not echo file paths.');
        }
    }

    public function testDiffRefusesSnapshotsOfDifferentTenantsUnlessAllowed(): void
    {
        $app = new SyntheticApplication();
        $introspector = $app->introspector();
        $alpha = $this->write($app->asTenant('tenant-alpha', static fn (): string => (new JsonExporter())->snapshot($introspector->snapshot())));
        $beta = $this->write($app->asTenant('tenant-beta', static fn (): string => (new JsonExporter())->snapshot($introspector->snapshot())));

        [$code, , $stderr] = $this->console(['inspect:diff', $alpha, $beta]);
        self::assertSame(65, $code);
        self::assertStringContainsString('tenant', $stderr);
        [$code] = $this->console(['inspect:diff', $alpha, $beta, '--allow-cross-tenant']);
        self::assertSame(0, $code);
    }

    public function testConfigurationValidatesItsInput(): void
    {
        $introspector = (new SyntheticApplication())->introspector();
        foreach ([['Production'], ['dev env'], ['']] as [$environment]) {
            try {
                new CommandsConfiguration($introspector, $environment);
                self::fail("'{$environment}' was accepted.");
            } catch (InvalidConfigurationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(InvalidConfigurationException::class);
        new CommandsConfiguration($introspector, 'development', sensitiveCategories: ['Schema!']);
    }

    /**
     * @param list<string> $tokens
     * @return array{int, string, string}
     */
    private function console(array $tokens, bool $allowSensitive = false, string $environment = 'development', bool $allowInProduction = false): array
    {
        $app = new SyntheticApplication();
        $registry = new CommandRegistry();
        IntrospectionCommands::register($registry, new CommandsConfiguration($app->introspector(SyntheticDatabase::memory()), $environment, $allowSensitive, $allowInProduction));
        $output = new BufferedOutput();
        $code = (new Application($registry, '0.1.0'))->runArguments($tokens, $output);
        $stdout = '';
        $stderr = '';
        foreach ($output->messages() as $message) {
            if ($message['channel'] === 'stderr') {
                $stderr .= $message['text'];
            } else {
                $stdout .= $message['text'];
            }
        }

        return [$code, $stdout, $stderr];
    }

    private function write(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'gt-introspection-snapshot-');
        self::assertIsString($path);
        file_put_contents($path, $contents);
        $this->files[] = $path;

        return $path;
    }
}
