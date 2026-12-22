<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Integration;

use Fiber;
use GouveaTech\Core\Lifecycle\WorkUnitType;
use GouveaTech\Introspection\Diff\SnapshotDiffer;
use GouveaTech\Introspection\Exception\CrossTenantSnapshotException;
use GouveaTech\Introspection\Examples\SyntheticApp\Probe;
use GouveaTech\Introspection\Examples\SyntheticApp\SyntheticApplication;
use GouveaTech\Introspection\Export\JsonExporter;
use GouveaTech\Introspection\Model\Snapshot;
use GouveaTech\Introspection\Serialization\SnapshotReader;
use GouveaTech\Introspection\Tenancy\SnapshotAccess;
use PHPUnit\Framework\TestCase;

/** Isolation between tenants, Fibers, execution scopes, applications, instances and successive runs. */
final class TenancyTest extends TestCase
{
    protected function setUp(): void
    {
        Probe::reset();
    }

    public function testEachSnapshotIsBoundToTheActiveTenant(): void
    {
        $app = new SyntheticApplication();
        $introspector = $app->introspector();
        $alpha = $app->asTenant('tenant-alpha', static fn (): Snapshot => $introspector->snapshot());
        $beta = $app->asTenant('tenant-beta', static fn (): Snapshot => $introspector->snapshot());
        $none = $introspector->snapshot();

        self::assertSame('text:tenant-alpha', $alpha->context->tenant);
        self::assertSame('text:tenant-beta', $beta->context->tenant);
        self::assertNull($none->context->tenant);
        self::assertNotSame($alpha->structuralHash(), $beta->structuralHash(), 'The tenant is part of the structural identity.');
        self::assertNull($app->tenants->current(), 'The tenant scope leaked after the run.');
        self::assertSame([], Probe::events());
    }

    public function testInterleavedFibersKeepTheirOwnTenant(): void
    {
        $app = new SyntheticApplication();
        $introspector = $app->introspector();
        $results = [];
        $fibers = [];
        foreach (['tenant-alpha', 'tenant-beta', 'tenant-alpha', 'tenant-beta'] as $index => $tenant) {
            $fibers[$index] = new Fiber(static function () use ($app, $introspector, $tenant, $index, &$results): void {
                $app->asTenant($tenant, static function () use ($introspector, $index, &$results): void {
                    Fiber::suspend();
                    $first = $introspector->snapshot();
                    Fiber::suspend();
                    $results[$index] = [$first->context->tenant, $introspector->snapshot()->context->tenant];
                });
            });
        }
        for ($round = 0; $round < 3; $round++) {
            foreach ($fibers as $fiber) {
                $round === 0 ? $fiber->start() : $fiber->resume();
            }
        }
        ksort($results);
        self::assertSame([
            ['text:tenant-alpha', 'text:tenant-alpha'],
            ['text:tenant-beta', 'text:tenant-beta'],
            ['text:tenant-alpha', 'text:tenant-alpha'],
            ['text:tenant-beta', 'text:tenant-beta'],
        ], $results);
        self::assertNull($app->tenants->current());
    }

    public function testAnExceptionInsideATenantDoesNotLeakTheContext(): void
    {
        $app = new SyntheticApplication();
        try {
            $app->asTenant('tenant-alpha', static function (): never {
                throw new \RuntimeException('synthetic failure');
            });
        } catch (\RuntimeException) {
        }
        self::assertNull($app->introspector()->snapshot()->context->tenant);
    }

    public function testTheCoreExecutionScopeIsRecordedButNotHashed(): void
    {
        $app = new SyntheticApplication();
        $introspector = $app->introspector();
        $outside = $introspector->snapshot();
        $inside = $app->container->runInScope(WorkUnitType::CLI_COMMAND, static fn (): Snapshot => $introspector->snapshot(), 'synthetic');
        self::assertInstanceOf(Snapshot::class, $inside);
        self::assertNull($outside->context->scopeType);
        self::assertSame('cli_command', $inside->context->scopeType);
        self::assertSame($outside->structuralHash(), $inside->structuralHash());
        self::assertSame(0, $app->container->activeScopeCount());
    }

    public function testSnapshotsAreNotHandedToAnotherTenantWithoutAuthorization(): void
    {
        $app = new SyntheticApplication();
        $introspector = $app->introspector();
        $alpha = $app->asTenant('tenant-alpha', static fn (): Snapshot => $introspector->snapshot());
        $beta = $app->asTenant('tenant-beta', static fn (): Snapshot => $introspector->snapshot());

        SnapshotAccess::assertReadable($alpha, 'text:tenant-alpha');
        SnapshotAccess::assertReadable($alpha, 'text:tenant-beta', crossTenantAuthorized: true);
        foreach (['text:tenant-beta', null] as $reader) {
            try {
                SnapshotAccess::assertReadable($alpha, $reader);
                self::fail('A snapshot crossed tenants without authorization.');
            } catch (CrossTenantSnapshotException) {
                $this->addToAssertionCount(1);
            }
        }
        try {
            (new SnapshotDiffer())->diff($alpha, $beta);
            self::fail('A cross-tenant diff ran without authorization.');
        } catch (CrossTenantSnapshotException) {
            $this->addToAssertionCount(1);
        }
        self::assertFalse((new SnapshotDiffer())->diff($alpha, $beta, allowCrossTenant: true)->identical());
    }

    public function testSuccessiveRunsInstancesAndApplicationsAreIndependentAndDeterministic(): void
    {
        $first = new SyntheticApplication();
        $second = new SyntheticApplication();
        $hashes = [];
        for ($run = 0; $run < 3; $run++) {
            $hashes[] = $first->introspector()->snapshot()->structuralHash();
            $hashes[] = $second->introspector()->snapshot()->structuralHash();
        }
        self::assertCount(1, array_unique($hashes), 'Equal applications must produce equal structural hashes on every run.');

        $second->container->instance('synthetic.extra', 'value');
        self::assertNotSame($first->introspector()->snapshot()->structuralHash(), $second->introspector()->snapshot()->structuralHash());
        self::assertSame($hashes[0], $first->introspector()->snapshot()->structuralHash(), 'A change in one application leaked into another.');
    }

    public function testATenantBoundSnapshotSurvivesTheJsonRoundTrip(): void
    {
        $app = new SyntheticApplication();
        $introspector = $app->introspector();
        $alpha = $app->asTenant('tenant-alpha', static fn (): Snapshot => $introspector->snapshot());
        $restored = (new SnapshotReader())->fromJson((new JsonExporter())->snapshot($alpha));
        self::assertSame('text:tenant-alpha', $restored->context->tenant);
        self::assertSame($alpha->structuralHash(), $restored->structuralHash());
    }
}
