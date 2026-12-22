<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Integration;

use GouveaTech\Introspection\Diff\SnapshotDiffer;
use GouveaTech\Introspection\Examples\SyntheticApp\SyntheticApplication;
use GouveaTech\Introspection\Export\ArrayExporter;
use GouveaTech\Introspection\Export\JsonExporter;
use GouveaTech\Introspection\Introspector;
use GouveaTech\Introspection\Limits;
use GouveaTech\Introspection\Tests\Fixtures\CallbackCollector;
use GouveaTech\Introspection\Tests\Fixtures\Data;
use GouveaTech\Introspection\Tests\Fixtures\MiniJsonSchema;
use GouveaTech\Introspection\Tests\Fixtures\SyntheticDatabase;
use PHPUnit\Framework\TestCase;

/** The JSON and array exports conform to the published, versioned JSON Schemas in resources/schema. */
final class SchemaConformanceTest extends TestCase
{
    private static function validator(): MiniJsonSchema
    {
        return new MiniJsonSchema(dirname(__DIR__, 2) . '/resources/schema');
    }

    public function testTheSchemasAreWellFormedJson(): void
    {
        foreach (['snapshot-v1.schema.json', 'diff-v1.schema.json'] as $file) {
            $schema = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/resources/schema/' . $file), true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($schema);
            self::assertSame('https://json-schema.org/draft/2020-12/schema', $schema['$schema']);
        }
    }

    public function testAFullSnapshotConforms(): void
    {
        $app = new SyntheticApplication();
        $snapshot = $app->introspector(SyntheticDatabase::memory())->snapshot();
        $fromJson = json_decode((new JsonExporter())->snapshot($snapshot), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame([], self::validator()->validate($fromJson, 'snapshot-v1.schema.json'));
        $fromArray = json_decode((string) json_encode((new ArrayExporter())->snapshot($snapshot)), true);
        self::assertSame([], self::validator()->validate($fromArray, 'snapshot-v1.schema.json'));
    }

    public function testTruncatedFailedAndPartialSnapshotsConform(): void
    {
        $snapshot = (new Introspector([
            new CallbackCollector('broken', 'custom', static function (): never {
            throw new \RuntimeException('synthetic');
        }),
            new CallbackCollector('big', 'custom', static fn (): array => ['items' => range(1, 50), 'text' => str_repeat('x', 300), 'map' => array_fill_keys(array_map(static fn (int $i): string => 'k' . $i, range(1, 50)), 1)]),
        ]))->snapshot();
        $limits = new Limits(maxElements: 10, maxDepth: 4, maxStringBytes: 64, maxOutputBytes: 1500);
        $document = json_decode((new JsonExporter($limits))->snapshot($snapshot), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($document);
        self::assertTrue($document['truncated']);
        self::assertSame([], self::validator()->validate($document, 'snapshot-v1.schema.json'));
        // Regression: the output limit stubs the largest data first and never turns a failed section into data
        // nor drops the diagnostic that explains the failure.
        $sections = Data::byId($document, 'sections');
        self::assertSame('max_output_bytes', Data::at($sections['big'], 'data', 'limit'));
        self::assertNull($sections['broken']['data']);
        self::assertSame('collector_failed', Data::at($sections['broken'], 'diagnostics', 0, 'code'));
    }

    public function testDiffsConform(): void
    {
        $app = new SyntheticApplication();
        $before = $app->introspector()->snapshot();
        $app->container->instance('synthetic.extra', ['enabled' => true]);
        $diff = (new SnapshotDiffer())->diff($before, $app->introspector()->snapshot());
        foreach ([new JsonExporter(), new JsonExporter(new Limits(maxOutputBytes: 1024))] as $exporter) {
            $document = json_decode($exporter->diff($diff), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame([], self::validator()->validate($document, 'diff-v1.schema.json'));
        }
    }

    public function testTheValidatorRejectsNonConformingDocuments(): void
    {
        $app = new SyntheticApplication();
        $document = json_decode((new JsonExporter())->snapshot($app->introspector()->snapshot()), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($document);
        $broken = Data::set($document, ['sections', 0, 'status'], 'failed');
        self::assertNotSame([], self::validator()->validate($broken, 'snapshot-v1.schema.json'), 'A failed section with data must not validate.');
        $broken = Data::set($document, ['sections', 0, 'data', 'x'], ['$status' => 'unavailable']);
        self::assertNotSame([], self::validator()->validate($broken, 'snapshot-v1.schema.json'), 'A marker without a reason must not validate.');
        $broken = $document;
        $broken['extra'] = 1;
        self::assertNotSame([], self::validator()->validate($broken, 'snapshot-v1.schema.json'));

        $broken = Data::set($document, ['sections', 0, 'status'], 'complete');
        $broken = Data::set($broken, ['sections', 0, 'data'], null);
        self::assertNotSame([], self::validator()->validate($broken, 'snapshot-v1.schema.json'), 'A non-failed section cannot have null data.');
    }
}
