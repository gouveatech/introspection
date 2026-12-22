<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Unit;

use DateTimeImmutable;
use Fiber;
use GouveaTech\Introspection\Collector\CollectionContext;
use GouveaTech\Introspection\Exception\IntrospectionException;
use GouveaTech\Introspection\Exception\InvalidConfigurationException;
use GouveaTech\Introspection\Exception\InvalidSnapshotException;
use GouveaTech\Introspection\Introspector;
use GouveaTech\Introspection\Model\Diagnostic;
use GouveaTech\Introspection\Model\Literal;
use GouveaTech\Introspection\Model\Section;
use GouveaTech\Introspection\Model\SectionStatus;
use GouveaTech\Introspection\Model\Snapshot;
use GouveaTech\Introspection\Model\SnapshotContext;
use GouveaTech\Introspection\Selection;
use GouveaTech\Introspection\Tenancy\FixedContextProvider;
use GouveaTech\Introspection\Tests\Fixtures\CallbackCollector;
use GouveaTech\Introspection\Tests\Fixtures\Data;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class IntrospectorTest extends TestCase
{
    public function testAFailingCollectorIsAFailedSectionWithoutItsMessage(): void
    {
        $snapshot = (new Introspector([
            new CallbackCollector('broken', 'custom', static function (CollectionContext $context): never {
                $context->report(Diagnostic::warning('before_failure', 'Reported before the failure.'));

                throw new RuntimeException('SQLSTATE[28000] password=synthetic-secret for mysql://u:p@db.invalid');
            }),
            CallbackCollector::returning('fine', ['ok' => true]),
        ]))->snapshot();

        $broken = $snapshot->section('broken');
        self::assertNotNull($broken);
        self::assertSame(SectionStatus::FAILED, $broken->status);
        self::assertNull($broken->data);
        self::assertSame(['before_failure', 'collector_failed'], array_map(static fn (Diagnostic $d): string => $d->code, $broken->diagnostics));
        self::assertTrue($snapshot->hasFailures());
        $exported = json_encode($snapshot->toArray(), JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('synthetic-secret', $exported);
        self::assertStringNotContainsString('SQLSTATE', $exported);
        self::assertStringContainsString('RuntimeException', $exported);
        self::assertSame(SectionStatus::COMPLETE, $snapshot->section('fine')?->status);
    }

    public function testObjectsInCollectorOutputFailTheSectionInsteadOfLeaking(): void
    {
        $snapshot = (new Introspector([CallbackCollector::returning('leaky', ['service' => new \ArrayObject(['secret' => 'x'])])]))->snapshot();
        self::assertSame(SectionStatus::FAILED, $snapshot->section('leaky')?->status);
        self::assertSame('invalid_metadata', $snapshot->section('leaky')->diagnostics[0]->code);
    }

    public function testWarningsMakeASectionPartialAndDiagnosticsAreRedacted(): void
    {
        $snapshot = (new Introspector([new CallbackCollector('warned', 'custom', static function (CollectionContext $context): array {
            $context->report(Diagnostic::warning('BAD CODE', "token=synthetic\e[31m"));
            $context->report(Diagnostic::info('note', 'informative only'));

            return [];
        })]))->snapshot();
        $section = $snapshot->section('warned');
        self::assertSame(SectionStatus::PARTIAL, $section?->status);
        self::assertSame('invalid_code', $section->diagnostics[0]->code);
        self::assertSame('[redacted diagnostic message]', $section->diagnostics[0]->message);
    }

    public function testSelectionByCategoryCollectorAndExclusion(): void
    {
        $introspector = new Introspector([
            CallbackCollector::returning('a', [], 'alpha'),
            CallbackCollector::returning('b', [], 'beta'),
            CallbackCollector::returning('c', [], 'beta'),
        ]);
        self::assertSame(['a' => 'alpha', 'b' => 'beta', 'c' => 'beta'], $introspector->collectors());
        self::assertSame(['b', 'c'], array_keys($introspector->snapshot(Selection::categories('beta'))->sections()));
        self::assertSame(['c'], array_keys($introspector->snapshot(Selection::collectors('c'))->sections()));
        self::assertSame(['a'], array_keys($introspector->snapshot(Selection::all()->excluding('beta'))->sections()));
        $this->expectException(InvalidConfigurationException::class);
        $introspector->snapshot(Selection::collectors('missing'));
    }

    public function testConfigurationErrorsAreRefused(): void
    {
        foreach ([
            static fn (): Introspector => new Introspector([CallbackCollector::returning('a', []), CallbackCollector::returning('a', [])]),
            static fn (): Introspector => new Introspector([CallbackCollector::returning('Bad Id', [])]),
            /** @phpstan-ignore argument.type (deliberately invalid input: a collector that is not a CollectorInterface) */
            static fn (): Introspector => new Introspector([new \stdClass()]),
            static fn (): Selection => Selection::categories(),
            static fn (): Selection => Selection::categories('../etc'),
        ] as $build) {
            try {
                $build();
                self::fail('Invalid configuration was accepted.');
            } catch (InvalidConfigurationException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testStructuralHashIgnoresTimeAndCoversTenantAndContent(): void
    {
        $clock = static fn (): DateTimeImmutable => new DateTimeImmutable('2026-01-01T00:00:00Z');
        $later = static fn (): DateTimeImmutable => new DateTimeImmutable('2027-06-01T10:00:00Z');
        $collectors = [CallbackCollector::returning('x', ['b' => 1, 'a' => [3, 2]])];
        $first = (new Introspector($collectors, clock: $clock))->snapshot();
        $second = (new Introspector($collectors, clock: $later))->snapshot();
        self::assertSame($first->structuralHash(), $second->structuralHash());
        self::assertNotSame($first->generatedAt, $second->generatedAt);

        $tenant = (new Introspector($collectors, context: new FixedContextProvider(new SnapshotContext('application', 'text:alpha'))))->snapshot();
        self::assertNotSame($first->structuralHash(), $tenant->structuralHash());
        $changed = (new Introspector([CallbackCollector::returning('x', ['b' => 1, 'a' => [2, 3]])]))->snapshot();
        self::assertNotSame($first->structuralHash(), $changed->structuralHash());
        self::assertSame('2026-01-01T00:00:00Z', $first->toArray()['generated_at']);
    }

    public function testContextLabelIsCleanedAndRedactedBeforeSnapshotCreation(): void
    {
        $snapshot = (new Introspector([], context: new FixedContextProvider(new SnapshotContext('password=synthetic-context-secret', scopeType: 'token=synthetic-scope-secret'))))->snapshot();

        self::assertStringNotContainsString('synthetic-context-secret', json_encode($snapshot->toArray(), JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('synthetic-scope-secret', json_encode($snapshot->toArray(), JSON_THROW_ON_ERROR));
        self::assertSame('[redacted:credential_assignment]', $snapshot->context->label);
        self::assertSame('[redacted:credential_assignment]', $snapshot->context->scopeType);
    }

    public function testSuccessiveRunsAndFibersDoNotShareCollectedData(): void
    {
        $counter = 0;
        $introspector = new Introspector([new CallbackCollector('run', 'custom', static function (CollectionContext $context) use (&$counter): array {
            ++$counter;
            $value = $counter;
            Fiber::getCurrent() === null || Fiber::suspend();

            return ['value' => $value, 'diagnostics_seen' => count($context->diagnostics())];
        })]);
        $a = new Fiber(static fn (): Snapshot => $introspector->snapshot());
        $b = new Fiber(static fn (): Snapshot => $introspector->snapshot());
        $a->start();
        $b->start();
        $b->resume();
        $a->resume();
        $snapA = $a->getReturn();
        $snapB = $b->getReturn();
        self::assertInstanceOf(Snapshot::class, $snapA);
        self::assertInstanceOf(Snapshot::class, $snapB);
        self::assertSame(['value' => 1, 'diagnostics_seen' => 0], $snapA->section('run')?->data);
        self::assertSame(['value' => 2, 'diagnostics_seen' => 0], $snapB->section('run')?->data);
        self::assertSame(['value' => 3, 'diagnostics_seen' => 0], $introspector->snapshot()->section('run')?->data);
    }

    public function testSnapshotsCannotHoldUnredactedValuesAndIntrospectorsAreNotSerializable(): void
    {
        try {
            new Section('x', 'custom', SectionStatus::COMPLETE, [new Literal('secret', 'password')]);
            self::fail('A section accepted an unredacted literal.');
        } catch (InvalidSnapshotException) {
            self::addToAssertionCount(1);
        }
        try {
            new Section('x', 'custom', SectionStatus::FAILED, []);
            self::fail('A failed section accepted data.');
        } catch (InvalidSnapshotException) {
            self::addToAssertionCount(1);
        }
        $this->expectException(IntrospectionException::class);
        serialize(new Introspector([]));
    }

    public function testLiteralsAreResolvedBeforeTheSnapshotExists(): void
    {
        $snapshot = (new Introspector([CallbackCollector::returning('x', ['default' => new Literal('changeme', 'password'), 'status' => new Literal('active', 'status')])]))->snapshot();
        $data = $snapshot->section('x')?->data;
        self::assertIsArray($data);
        self::assertSame('active', $data['status']);
        self::assertSame(['$status' => 'redacted', 'reason' => 'sensitive_name'], Data::at($snapshot->toArray(), 'sections', 0, 'data', 'default'));
    }
}
