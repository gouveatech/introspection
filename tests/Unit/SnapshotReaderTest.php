<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Unit;

use GouveaTech\Introspection\Exception\InvalidSnapshotException;
use GouveaTech\Introspection\Export\JsonExporter;
use GouveaTech\Introspection\Introspector;
use GouveaTech\Introspection\Limits;
use GouveaTech\Introspection\Model\Redacted;
use GouveaTech\Introspection\Model\Truncated;
use GouveaTech\Introspection\Model\Unavailable;
use GouveaTech\Introspection\Serialization\SnapshotReader;
use GouveaTech\Introspection\Tests\Fixtures\CallbackCollector;
use GouveaTech\Introspection\Tests\Fixtures\Data;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SnapshotReaderTest extends TestCase
{
    public function testAnExportedSnapshotReadsBackWithTheSameHash(): void
    {
        $snapshot = (new Introspector([CallbackCollector::returning('x', ['a' => new Unavailable('r'), 'b' => new Redacted('s'), 'c' => str_repeat('x', 3000), 'd' => [1, 2]])]))->snapshot();
        $read = (new SnapshotReader())->fromJson((new JsonExporter())->snapshot($snapshot));
        self::assertSame($snapshot->structuralHash(), $read->structuralHash());
        $data = $read->section('x')?->data;
        self::assertIsArray($data);
        self::assertInstanceOf(Unavailable::class, $data['a']);
        self::assertInstanceOf(Redacted::class, $data['b']);
        self::assertInstanceOf(Truncated::class, $data['c']);
    }

    public function testDocumentsWithoutAHashAreRejected(): void
    {
        $document = json_decode((new JsonExporter())->snapshot((new Introspector([CallbackCollector::returning('x', ['a' => 'ok'])]))->snapshot()), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($document);
        unset($document['structural_hash']);

        $this->expectException(InvalidSnapshotException::class);
        (new SnapshotReader())->fromArray($document);
    }

    /** @return iterable<string, array{\Closure(array<mixed>): array<mixed>}> */
    public static function corruptions(): iterable
    {
        yield 'wrong schema' => [static fn (array $d): array => ['schema' => 'other'] + $d];
        yield 'future version' => [static function (array $d): array { $d['schema_version'] = 2; return $d; }];
        yield 'export was truncated' => [static function (array $d): array { $d['truncated'] = true; return $d; }];
        yield 'missing truncation flag' => [static function (array $d): array { unset($d['truncated']); return $d; }];
        yield 'missing generator name' => [static function (array $d): array { self::assertIsArray($d['generator']); unset($d['generator']['name']); return $d; }];
        yield 'unknown top-level property' => [static function (array $d): array { $d['unexpected'] = true; return $d; }];
        yield 'missing scope context key' => [static function (array $d): array { self::assertIsArray($d['context']); unset($d['context']['scope_type']); return $d; }];
        yield 'tampered content' => [static function (array $d): array { return Data::set($d, ['sections', 0, 'data', 'a'], 'changed'); }];
        yield 'tampered diagnostic message' => [static function (array $d): array { return Data::set($d, ['sections', 0, 'diagnostics'], [['severity' => 'warning', 'code' => 'changed', 'message' => 'different message']]); }];
        yield 'forged marker' => [static function (array $d): array { return Data::set($d, ['sections', 0, 'data', 'a'], ['$status' => 'unavailable', 'reason' => 'x', 'extra' => 1]); }];
        yield 'unknown status' => [static function (array $d): array { return Data::set($d, ['sections', 0, 'status'], 'great'); }];
        yield 'failed with data' => [static function (array $d): array { return Data::set($d, ['sections', 0, 'status'], 'failed'); }];
        yield 'bad diagnostic code' => [static function (array $d): array { return Data::set($d, ['sections', 0, 'diagnostics'], [['severity' => 'info', 'code' => 'Bad Code', 'message' => 'm']]); }];
        yield 'bad context' => [static function (array $d): array { $d['context'] = ['label' => "x\n"]; return $d; }];
        yield 'unexpected section property' => [static function (array $d): array { self::assertIsArray($d['sections']); self::assertIsArray($d['sections'][0]); $d['sections'][0]['unexpected'] = true; return $d; }];
        yield 'unexpected diagnostic property' => [static function (array $d): array { self::assertIsArray($d['sections']); self::assertIsArray($d['sections'][0]); $d['sections'][0]['diagnostics'] = [['severity' => 'info', 'code' => 'note', 'message' => 'x', 'extra' => true]]; return $d; }];
        yield 'duplicate section' => [static function (array $d): array { return Data::set($d, ['sections', 1], Data::at($d, 'sections', 0)); }];
        yield 'bad date' => [static function (array $d): array { $d['generated_at'] = 'yesterday'; return $d; }];
    }

    /** @param \Closure(array<mixed>): array<mixed> $corrupt */
    #[DataProvider('corruptions')]
    public function testInvalidDocumentsAreRefused(\Closure $corrupt): void
    {
        $document = json_decode((new JsonExporter())->snapshot((new Introspector([CallbackCollector::returning('x', ['a' => 'ok'])]))->snapshot()), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($document);
        $this->expectException(InvalidSnapshotException::class);
        (new SnapshotReader())->fromArray($corrupt($document));
    }

    public function testSizeDepthAndSyntaxAreBounded(): void
    {
        foreach (['{not json', str_repeat('[', 300) . str_repeat(']', 300), '"string"'] as $json) {
            try {
                (new SnapshotReader())->fromJson($json);
                self::fail('An invalid document was accepted.');
            } catch (InvalidSnapshotException) {
                self::addToAssertionCount(1);
            }
        }
        $this->expectException(InvalidSnapshotException::class);
        (new SnapshotReader(maxBytes: 10))->fromJson('{"schema": "gouveatech.introspection.snapshot"}');
    }

    public function testDuplicateJsonObjectKeysAreRefusedIncludingEscapedDuplicates(): void
    {
        $document = json_decode((new JsonExporter())->snapshot((new Introspector([CallbackCollector::returning('x', ['ok' => true])]))->snapshot()), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($document);
        $json = json_encode($document, JSON_THROW_ON_ERROR);
        foreach ([
            str_replace('"tenant":null', '"tenant":null,"tenant":null', $json),
            str_replace('"tenant":null', '"tenant":null,"\\u0074enant":null', $json),
        ] as $duplicate) {
            self::assertNotSame($json, $duplicate, 'The duplicate-key fixture must alter the JSON source.');
            try {
                (new SnapshotReader())->fromJson($duplicate);
                self::fail('Duplicate JSON object keys were accepted.');
            } catch (InvalidSnapshotException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testMissingFilesAreRefused(): void
    {
        $this->expectException(InvalidSnapshotException::class);
        (new SnapshotReader())->fromFile(__DIR__ . '/does-not-exist.json');
    }

    public function testStricterReaderLimitsAreDetectedThroughTheHash(): void
    {
        $json = (new JsonExporter())->snapshot((new Introspector([CallbackCollector::returning('x', ['a' => [1, 2, 3]])]))->snapshot());
        $this->expectException(InvalidSnapshotException::class);
        (new SnapshotReader(limits: new Limits(maxElements: 1)))->fromJson($json);
    }

    public function testImportedContextLabelIsRedactedBeforeItCanBeExported(): void
    {
        $snapshot = new \GouveaTech\Introspection\Model\Snapshot(
            new \GouveaTech\Introspection\Model\SnapshotContext('password=synthetic-context-secret'),
            [],
            '2026-01-01T00:00:00Z',
        );
        $json = (new JsonExporter())->snapshot($snapshot);

        $this->expectException(InvalidSnapshotException::class);
        (new SnapshotReader())->fromJson($json);
    }

    public function testInvalidSnapshotDoesNotEchoAttackerControlledSectionId(): void
    {
        $document = json_decode((new JsonExporter())->snapshot((new Introspector([CallbackCollector::returning('x', ['ok' => true])]))->snapshot()), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($document);
        self::assertIsArray($document['sections']);
        self::assertIsArray($document['sections'][0]);
        $document['sections'][0]['id'] = 'syntheticsecret';
        $document['sections'][] = $document['sections'][0];

        try {
            (new SnapshotReader())->fromArray($document);
            self::fail('A duplicate section was accepted.');
        } catch (InvalidSnapshotException $invalid) {
            self::assertStringNotContainsString('syntheticsecret', $invalid->getMessage());
        }
    }

    public function testImportedMarkerReasonsAndPreviewsPassThroughRedaction(): void
    {
        $markerCases = [
            [
                'expected' => new \GouveaTech\Introspection\Model\Unavailable('[redacted:credential_assignment]'),
                'external' => ['$status' => 'unavailable', 'reason' => 'token=synthetic-import-secret'],
            ],
            [
                'expected' => new Redacted('personal_data_email'),
                'external' => ['$status' => 'truncated', 'limit' => 'max_string_bytes', 'omitted' => 3, 'preview' => 'operator@example.invalid'],
            ],
        ];
        foreach ($markerCases as $case) {
            $expected = new \GouveaTech\Introspection\Model\Snapshot(
                new \GouveaTech\Introspection\Model\SnapshotContext(),
                [new \GouveaTech\Introspection\Model\Section('x', 'custom', \GouveaTech\Introspection\Model\SectionStatus::COMPLETE, $case['expected'])],
                '2026-01-01T00:00:00Z',
            );
            $document = $expected->toArray();
            $document['truncated'] = false;
            self::assertIsArray($document['sections']);
            self::assertIsArray($document['sections'][0]);
            $document['sections'][0]['data'] = $case['external'];

            $read = (new SnapshotReader())->fromArray($document);
            self::assertSame($expected->structuralHash(), $read->structuralHash());
            self::assertStringNotContainsString('synthetic-import-secret', serialize($read->toArray()));
            self::assertStringNotContainsString('operator@example.invalid', serialize($read->toArray()));
        }
    }
}
