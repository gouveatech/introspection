<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Integration;

use GouveaTech\Introspection\Collector\Database\MySqlSchemaReader;
use GouveaTech\Introspection\Collector\Database\PostgreSqlSchemaReader;
use GouveaTech\Introspection\Collector\Database\SqliteSchemaReader;
use GouveaTech\Introspection\Examples\SyntheticApp\Probe;
use GouveaTech\Introspection\Examples\SyntheticApp\SyntheticApplication;
use GouveaTech\Introspection\Export\AgentContextExporter;
use GouveaTech\Introspection\Export\ArrayExporter;
use GouveaTech\Introspection\Export\JsonExporter;
use GouveaTech\Introspection\Export\MarkdownExporter;
use GouveaTech\Introspection\Model\SectionStatus;
use GouveaTech\Introspection\Reflection\ClassLoadingPolicy;
use GouveaTech\Introspection\Tests\Fixtures\Data;
use GouveaTech\Introspection\Tests\Fixtures\Secrets;
use GouveaTech\Introspection\Tests\Fixtures\SyntheticDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The proofs the mission asks for, on the synthetic application wired with the official packages: introspection runs
 * no factory, constructor, controller action, middleware, attribute, template, provider hook, module hook, component,
 * command factory or listener; reads no table row; exports no secret; and leaves the container unchanged.
 */
final class NonExecutionProofTest extends TestCase
{
    protected function setUp(): void
    {
        Probe::reset();
    }

    public function testAFullSnapshotRunsNoApplicationCodeAndChangesNothing(): void
    {
        $app = new SyntheticApplication();
        $containerBefore = $app->container->inspect();
        $routesBefore = count($app->router->routes());
        $introspector = $app->introspector(SyntheticDatabase::memory());
        $includedBefore = get_included_files();
        $declaredBefore = get_declared_classes();
        Probe::reset();

        $snapshot = $introspector->snapshot();

        self::assertSame([], Probe::events(), 'Introspection ran application code: ' . implode(', ', Probe::events()));
        self::assertSame($containerBefore, $app->container->inspect(), 'The container changed.');
        self::assertNull($app->container->currentScope());
        self::assertFalse($app->container->isFrozen());
        self::assertSame($routesBefore, count($app->router->routes()));
        $newFiles = array_diff(get_included_files(), $includedBefore);
        foreach ($newFiles as $file) {
            self::assertStringNotContainsString(DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR, $file, 'A template was included.');
        }
        foreach (['handler:health', 'factory:InvoiceNumberer', 'construct:CustomerController', 'middleware:RequireLogin', 'attribute:Audited', 'component:render', 'command:factory', 'listener:CustomerRegistered'] as $never) {
            self::assertNotContains($never, Probe::events());
        }
        self::assertGreaterThanOrEqual(count($declaredBefore), count(get_declared_classes()));

        $ids = [];
        foreach ($snapshot->sections() as $section) {
            $ids[] = $section->id;
            self::assertSame(SectionStatus::COMPLETE, $section->status, $section->id . ' is ' . $section->status->value);
        }
        self::assertSame(['console', 'container', 'events', 'mvc', 'php', 'providers', 'routes.http', 'schema.sqlite'], $ids);
        self::assertFalse($snapshot->hasFailures());
    }

    public function testFactoriesInstancesAndParameterValuesAreNeverCollected(): void
    {
        $app = new SyntheticApplication();
        $byId = Data::byId($app->introspector()->snapshot()->section('container')?->data, 'services');
        $factory = $byId['GouveaTech\\Introspection\\Examples\\SyntheticApp\\Service\\InvoiceNumberer'];
        self::assertSame('factory', $factory['kind']);
        self::assertSame(['$status' => 'unavailable', 'reason' => 'factory_return_type_not_exposed_by_core'], Data::marker($factory, 'class'));
        self::assertSame('instance', $byId['synthetic.settings']['kind']);
        self::assertSame('alias', $byId['customers']['kind']);
        $manual = $byId['GouveaTech\\Introspection\\Examples\\SyntheticApp\\Service\\InvoiceNumberer.manual'];
        self::assertSame(['prefix'], $manual['parameter_names']);
        self::assertSame([], Probe::events());
    }

    public function testRoutesReportDeclaredSecurityMetadataOnly(): void
    {
        $app = new SyntheticApplication();
        $byId = Data::byId($app->introspector()->snapshot()->section('routes.http')?->data, 'routes');
        self::assertSame(['DELETE /customers/{id}', 'GET /customers', 'GET /customers/{id}', 'GET /health'], self::sorted(array_keys($byId)));
        $destroy = $byId['DELETE /customers/{id}'];
        self::assertSame('declared_metadata_only', Data::at($destroy, 'security', 'evidence'));
        self::assertSame('declared', Data::at($destroy, 'security', 'authentication_middleware'));
        self::assertSame('declared', Data::at($destroy, 'security', 'authorization_middleware'));
        self::assertSame(['$status' => 'unavailable', 'reason' => 'required_permission_not_exposed_by_the_middleware'], Data::marker($destroy, 'security', 'required_permission'));
        self::assertSame([['id' => 'id', 'constraint' => '[0-9]+']], $destroy['parameters']);
        self::assertSame('not_declared', Data::at($byId['GET /health'], 'security', 'authentication_middleware'));
        self::assertSame([], Probe::events());
    }

    public function testMvcReportsViewNamesWithoutTemplateContent(): void
    {
        $app = new SyntheticApplication();
        $json = (new JsonExporter())->snapshot($app->introspector()->snapshot());
        $actions = array_map(static fn (array $action): mixed => $action['declared'] ?? null, Data::byId($app->introspector()->snapshot()->section('mvc')?->data, 'controllers', 0, 'actions'));
        self::assertSame(['destroy' => false, 'index' => true, 'show' => true], $actions);
        self::assertStringNotContainsString('Probe::hit', $json);
        self::assertStringNotContainsString('<?php', $json);
        self::assertSame([], Probe::events());
    }

    public function testLoadedOnlyPolicyStillRunsNoCode(): void
    {
        $app = new SyntheticApplication();
        $snapshot = $app->introspector(null, ['main'], ClassLoadingPolicy::LOADED_ONLY)->snapshot();
        self::assertFalse($snapshot->hasFailures());
        self::assertSame([], Probe::events());
    }

    /** @return iterable<string, array{string}> */
    public static function formats(): iterable
    {
        yield 'json' => ['json'];
        yield 'markdown' => ['markdown'];
        yield 'context' => ['context'];
        yield 'array' => ['array'];
    }

    #[DataProvider('formats')]
    public function testNoSecretPersonalDatumOrRowReachesAnyExport(string $format): void
    {
        $app = new SyntheticApplication();
        $snapshot = $app->introspector(SyntheticDatabase::memory())->snapshot();
        $output = match ($format) {
            'json' => (new JsonExporter())->snapshot($snapshot),
            'markdown' => (new MarkdownExporter())->snapshot($snapshot),
            'context' => (new AgentContextExporter())->snapshot($snapshot),
            default => serialize((new ArrayExporter())->snapshot($snapshot)),
        };
        foreach (Secrets::ALL as $label => $secret) {
            self::assertStringNotContainsString($secret, $output, "{$label} leaked in the {$format} export.");
        }
        self::assertStringNotContainsString(str_replace('\\', '/', dirname(__DIR__, 2)), str_replace('\\', '/', $output), 'An absolute path leaked.');
    }

    public function testEverySchemaQueryIsAFixedReadOnlySelect(): void
    {
        foreach ([SqliteSchemaReader::class, MySqlSchemaReader::class, PostgreSqlSchemaReader::class] as $reader) {
            $queries = $reader::queries();
            self::assertNotSame([], $queries);
            foreach ($queries as $name => $sql) {
                $normalized = strtoupper(ltrim($sql));
                self::assertTrue(str_starts_with($normalized, 'SELECT ') || str_starts_with($normalized, 'WITH '), "{$reader}::{$name} is not a SELECT.");
                self::assertStringNotContainsString(';', $sql, "{$reader}::{$name} could stack statements.");
                self::assertDoesNotMatchRegularExpression('/\b(INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|GRANT|REVOKE|ATTACH|DETACH|VACUUM|LOCK|CALL|EXEC|COPY|SET)\b/i', preg_replace("/'[^']*'/", "''", $sql) ?? $sql, "{$reader}::{$name} has a write keyword.");
                self::assertDoesNotMatchRegularExpression('/\{|\$\w/', $sql, "{$reader}::{$name} is interpolated.");
            }
        }
    }

    /**
     * @param list<string> $values
     * @return list<string>
     */
    private static function sorted(array $values): array
    {
        sort($values, SORT_STRING);

        return $values;
    }
}
