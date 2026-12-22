<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Unit;

use GouveaTech\Introspection\Exception\InvalidConfigurationException;
use GouveaTech\Introspection\Introspector;
use GouveaTech\Introspection\Collector\Php\ClassCollector;
use GouveaTech\Introspection\Export\JsonExporter;
use GouveaTech\Introspection\Model\Redacted;
use GouveaTech\Introspection\Model\SectionStatus;
use GouveaTech\Introspection\Model\Unavailable;
use GouveaTech\Introspection\Reflection\CallableDescriber;
use GouveaTech\Introspection\Reflection\ClassLoadingPolicy;
use GouveaTech\Introspection\Reflection\ClassMetadataReader;
use GouveaTech\Introspection\Support\ClassNames;
use GouveaTech\Introspection\Support\PathPolicy;
use GouveaTech\Introspection\Tests\Fixtures\Data;
use GouveaTech\Introspection\Tests\Fixtures\Php\Credential;
use GouveaTech\Introspection\Tests\Fixtures\Php\ReportService;
use GouveaTech\Introspection\Tests\Fixtures\Php\Reporting;
use GouveaTech\Introspection\Tests\Fixtures\Php\Spy;
use GouveaTech\Introspection\Tests\Fixtures\Php\Timestamps;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ReflectionTest extends TestCase
{
    protected function setUp(): void
    {
        Spy::$events = [];
    }

    public function testDescribesClassesWithoutRunningAnyOfTheirCode(): void
    {
        $reader = new ClassMetadataReader(ClassLoadingPolicy::AUTOLOAD, new PathPolicy(dirname(__DIR__, 2)));
        $class = $reader->describe(ReportService::class);
        self::assertIsArray($class);
        self::assertSame([], Spy::$events, 'Reflection ran application code.');

        self::assertSame('class', $class['kind']);
        self::assertTrue($class['final']);
        self::assertSame('GouveaTech\\Introspection\\Tests\\Fixtures\\Php\\BaseService', $class['parent']);
        self::assertSame([Reporting::class], $class['interfaces']);
        self::assertSame([Timestamps::class], $class['traits']);
        self::assertSame('tests/Fixtures/Php/ReportService.php', $class['file']);
        self::assertCount(2, Data::arr($class, 'attributes'));
        self::assertEquals(new Unavailable('attribute_arguments_not_evaluated'), Data::at($class, 'attributes', 0, 'arguments'));

        $methods = Data::byId($class, 'methods');
        self::assertSame(['__construct', 'create', 'name', 'report', 'touch'], array_keys($methods));
        self::assertArrayNotHasKey('hidden', $methods);
        self::assertTrue($methods['create']['static']);
        self::assertSame('static', $methods['create']['return_type']);
        self::assertSame(ReportService::class, $methods['touch']['declaring_class'], 'PHP reports trait methods as declared by the using class.');

        $constructor = Data::byId($methods['__construct'], 'parameters');
        self::assertTrue($constructor['clock']['has_default']);
        self::assertTrue($constructor['clock']['promoted']);
        self::assertEquals(new Unavailable('default_not_evaluated'), $constructor['clock']['default']);
        self::assertSame('string|int', $constructor['limit']['type']);
        self::assertTrue($constructor['tags']['variadic']);
        self::assertCount(1, Data::arr($constructor['clock'], 'attributes'));

        $report = Data::byId($methods['report'], 'parameters');
        self::assertTrue($report['out']['by_reference']);
        self::assertTrue($report['out']['nullable']);
        self::assertSame([], Spy::$events);
    }

    public function testInterfacesTraitsAndEnums(): void
    {
        $reader = new ClassMetadataReader();
        self::assertSame('interface', Data::at($reader->describe(Reporting::class), 'kind'));
        self::assertSame('trait', Data::at($reader->describe(Timestamps::class), 'kind'));

        $snapshot = (new Introspector([new ClassCollector([Credential::class])]))->snapshot();
        $enum = Data::arr($snapshot->section('php')?->data, 'classes', 0);
        self::assertSame('enum', $enum['kind']);
        self::assertSame(['PUBLIC', 'TOKEN'], Data::column($enum, 'id', 'enum'));
        self::assertSame('public', Data::at($enum, 'enum', 0, 'value'));
        self::assertInstanceOf(Redacted::class, Data::at($enum, 'enum', 1, 'value'), 'An enum value owned by a sensitive name must be redacted.');
        self::assertStringNotContainsString('tok_synthetic_enum_secret', (new JsonExporter())->snapshot($snapshot));
    }

    public function testLoadedOnlyPolicyNeverTriggersAutoloaders(): void
    {
        $requested = [];
        $spy = static function (string $class) use (&$requested): void {
            $requested[] = $class;
        };
        spl_autoload_register($spy);
        try {
            $declared = get_declared_classes();
            $reader = new ClassMetadataReader(ClassLoadingPolicy::LOADED_ONLY);
            self::assertEquals(new Unavailable('class_not_loaded_and_autoload_disabled'), $reader->describe('Synthetic\\Never\\Loaded'));
            self::assertSame([], $requested);
            self::assertSame($declared, get_declared_classes());

            (new ClassMetadataReader(ClassLoadingPolicy::AUTOLOAD))->describe('Synthetic\\Never\\Loaded');
            self::assertContains('Synthetic\\Never\\Loaded', $requested);
        } finally {
            spl_autoload_unregister($spy);
        }
    }

    public function testThrowingAutoloadersAndInvalidNamesAreContained(): void
    {
        $thrower = static function (string $class): void {
            if (str_starts_with($class, 'Exploding\\')) {
                throw new RuntimeException('autoloader failure with password=synthetic');
            }
        };
        spl_autoload_register($thrower);
        try {
            $reader = new ClassMetadataReader();
            self::assertEquals(new Unavailable('class_not_found'), $reader->describe('Exploding\\Thing'));
            self::assertEquals(new Unavailable('invalid_class_name'), $reader->describe('../../etc/passwd'));
            self::assertEquals(new Unavailable('invalid_class_name'), $reader->describe("Foo\0Bar"));
        } finally {
            spl_autoload_unregister($thrower);
        }
        $this->expectException(InvalidConfigurationException::class);
        new ClassCollector(['not a class name']);
    }

    public function testAnonymousClassNamesNeverLeakTheirFilePath(): void
    {
        $anonymous = new class () {
            public function __invoke(): void
            {
            }
        };
        self::assertStringContainsString("\0", $anonymous::class);
        $display = ClassNames::of($anonymous);
        self::assertSame('class@anonymous', $display);
        self::assertSame('class@anonymous::handle', ClassNames::display($anonymous::class . '::handle'));
        $described = (new CallableDescriber(new ClassMetadataReader()))->describe([$anonymous, '__invoke']);
        self::assertSame('class@anonymous', $described['class']);
        self::assertStringNotContainsString('ReflectionTest.php', (string) json_encode($described));
    }

    public function testCallablesAreDescribedWithoutBeingCalled(): void
    {
        $describer = new CallableDescriber(new ClassMetadataReader());
        $closure = static function (int $id, string ...$rest): string {
            Spy::$events[] = 'closure called';

            return '';
        };
        $described = $describer->describe($closure);
        self::assertSame('closure', $described['type']);
        self::assertIsArray($described['signature']);
        self::assertSame('string', $described['signature']['return_type']);
        self::assertSame(['type' => 'method', 'class' => ReportService::class, 'method' => 'create', 'static' => true], $describer->describe(ReportService::class . '::create'));
        self::assertSame(['type' => 'function', 'function' => 'strlen'], $describer->describe('strlen'));
        self::assertSame([], Spy::$events);
    }

    public function testPathsOutsideTheProjectRootAreRedacted(): void
    {
        $policy = new PathPolicy(dirname(__DIR__, 2));
        self::assertSame('composer.json', $policy->display(dirname(__DIR__, 2) . '/composer.json'));
        self::assertEquals(new Redacted('path_outside_project_root'), $policy->display(sys_get_temp_dir()));
        self::assertEquals(new Redacted('path_without_project_root'), (new PathPolicy())->display(__FILE__));
        self::assertEquals(new Redacted('path_outside_project_root'), $policy->display(dirname(__DIR__, 2) . '/../outside/../../x'));
        $this->expectException(InvalidConfigurationException::class);
        new PathPolicy(__DIR__ . '/missing-directory');
    }

    public function testAClassCollectorReportsWhatItCouldNotDescribe(): void
    {
        $snapshot = (new Introspector([new ClassCollector([ReportService::class, 'Synthetic\\Missing'])]))->snapshot();
        $section = $snapshot->section('php');
        self::assertSame(SectionStatus::PARTIAL, $section?->status);
        self::assertSame('classes_unavailable', $section->diagnostics[0]->code);
        self::assertSame([], Spy::$events);
    }
}
