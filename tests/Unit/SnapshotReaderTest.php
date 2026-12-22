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

    public function testDocumentsWithoutAHashAreStillRedactedOnRead(): void
    {
        $document = json_decode((new JsonExporter())->snapshot((new Introspector([CallbackCollector::returning('x', ['a' => 'ok'])]))->snapshot()), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($document);
        unset($document['structural_hash']);
        $document = Data::set($document, ['sections', 0, 'data', 'a'], "-----BEGIN PRIVATE KEY-----\e]0;x");
        $read = (new SnapshotReader())->fromArray($document);
        $data = $read->section('x')?->data;
        self::assertIsArray($data);
        self::assertInstanceOf(Redacted::class, $data['a']);
    }

    /** @return iterable<string, array{\Closure(array<mixed>): array<mixed>}> */
    public static function corruptions(): iterable
    {
        yield 'wrong schema' => [static fn (array $d): array => ['schema' => 'other'] + $d];
        yield 'future version' => [static function (array $d): array { $d['schema_version'] = 2; return $d; }];
        yield 'export was truncated' => [static function (array $d): array { $d['truncated'] = true; return $d; }];
        yield 'tampered content' => [static function (array $d): array { return Data::set($d, ['sections', 0, 'data', 'a'], 'changed'); }];
        yield 'forged marker' => [static function (array $d): array { unset($d['structural_hash']); return Data::set($d, ['sections', 0, 'data', 'a'], ['$status' => 'unavailable', 'reason' => 'x', 'extra' => 1]); }];
        yield 'unknown status' => [static function (array $d): array { return Data::set($d, ['sections', 0, 'status'], 'great'); }];
        yield 'failed with data' => [static function (array $d): array { unset($d['structural_hash']); return Data::set($d, ['sections', 0, 'status'], 'failed'); }];
        yield 'bad diagnostic code' => [static function (array $d): array { return Data::set($d, ['sections', 0, 'diagnostics'], [['severity' => 'info', 'code' => 'Bad Code', 'message' => 'm']]); }];
        yield 'bad context' => [static function (array $d): array { $d['context'] = ['label' => "x\n"]; return $d; }];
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
}
