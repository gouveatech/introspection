<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Integration;

use GouveaTech\Core\Module\Module;
use GouveaTech\Events\ListenerRegistry;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Routing\ControllerResolver;
use GouveaTech\Http\Routing\Router as HttpRouter;
use GouveaTech\Core\Container\Container;
use GouveaTech\Introspection\Collector\Core\ProviderCollector;
use GouveaTech\Introspection\Collector\Events\EventListenerCollector;
use GouveaTech\Introspection\Collector\Http\HttpRouteCollector;
use GouveaTech\Introspection\Collector\Router\StandaloneRouteCollector;
use GouveaTech\Introspection\Exception\InvalidConfigurationException;
use GouveaTech\Introspection\Export\JsonExporter;
use GouveaTech\Introspection\Introspector;
use GouveaTech\Introspection\Model\SectionStatus;
use GouveaTech\Introspection\Tests\Fixtures\Data;
use GouveaTech\Introspection\Tests\Fixtures\Php\Spy;
use GouveaTech\Router\Request;
use GouveaTech\Router\Response;
use GouveaTech\Router\Router as StandaloneRouter;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use ReflectionClass;

/** Collectors against the real published contracts: HTTP router, standalone router, events and Core modules. */
final class CollectorsTest extends TestCase
{
    protected function setUp(): void
    {
        Spy::$events = [];
    }

    public function testTheBuiltInSecurityMiddlewareNamesAreTheRealPublishedClasses(): void
    {
        foreach ([...HttpRouteCollector::AUTHENTICATION_MIDDLEWARES, ...HttpRouteCollector::AUTHORIZATION_MIDDLEWARES] as $class) {
            self::assertTrue(class_exists($class), "{$class} does not exist in the published package.");
            self::assertTrue((new ReflectionClass($class))->implementsInterface(MiddlewareInterface::class), "{$class} is not a PSR-15 middleware.");
        }
    }

    public function testTheRealAuthenticationAndAuthorizationMiddlewaresAreRecognisedAsDeclarationsOnly(): void
    {
        $router = self::httpRouter();
        // Instances made without their constructors: the collector only looks at the class, it never calls them.
        $authentication = (new ReflectionClass(HttpRouteCollector::AUTHENTICATION_MIDDLEWARES[0]))->newInstanceWithoutConstructor();
        $authorization = (new ReflectionClass(HttpRouteCollector::AUTHORIZATION_MIDDLEWARES[0]))->newInstanceWithoutConstructor();
        self::assertInstanceOf(MiddlewareInterface::class, $authentication);
        self::assertInstanceOf(MiddlewareInterface::class, $authorization);
        $router->get('/reports', static function (): never {
            throw new \LogicException('never');
        })->middleware($authentication, $authorization);

        $security = Data::arr((new Introspector([new HttpRouteCollector($router)]))->snapshot()->section('routes.http')?->data, 'routes', 0, 'security');
        self::assertSame('declared', $security['authentication_middleware']);
        self::assertSame('declared', $security['authorization_middleware']);
        self::assertSame('declared_metadata_only', $security['evidence']);
        self::assertSame(['$status' => 'unavailable', 'reason' => 'required_permission_not_exposed_by_the_middleware'], Data::marker($security, 'required_permission'));
    }

    public function testAnonymousMiddlewaresNeverLeakTheirFilePath(): void
    {
        $router = self::httpRouter();
        $router->post('/hooks/{provider}', static function (): never {
            throw new \LogicException('never');
        })
            ->where('provider', '[a-z]+')
            ->middleware(new class () implements MiddlewareInterface {
                public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
                {
                    Spy::$events[] = 'anonymous middleware';

                    return $handler->handle($request);
                }
            });
        $snapshot = (new Introspector([new HttpRouteCollector($router)]))->snapshot();
        $route = Data::arr($snapshot->section('routes.http')?->data, 'routes', 0);
        // PHP names an anonymous class after its first interface; the file path and line suffix are removed.
        self::assertSame(MiddlewareInterface::class . '@anonymous', Data::at($route, 'middlewares', 0, 'class'));
        self::assertSame([['id' => 'provider', 'constraint' => '[a-z]+']], $route['parameters']);
        $json = (new JsonExporter())->snapshot($snapshot);
        self::assertStringNotContainsString('CollectorsTest.php', $json);
        self::assertStringNotContainsString('\u0000', $json);
        self::assertSame([], Spy::$events);
    }

    public function testStandaloneRouterRoutesReportOnlyWhatItsContractExposes(): void
    {
        $router = new StandaloneRouter();
        $routes = [
            'customers.show' => $router->get('/customers/{id}', static function (Request $request): Response {
                Spy::$events[] = 'standalone handler';

                return new Response(500, [], 'never');
            })->whereNumber('id')->middleware(static function (Request $request, callable $next): Response {
                Spy::$events[] = 'standalone middleware';

                $response = $next($request);

                return $response instanceof Response ? $response : new Response(500);
            }),
            'health' => $router->get('/health', static fn (): Response => new Response(500, [], 'never')),
        ];
        $section = (new Introspector([new StandaloneRouteCollector($routes)]))->snapshot()->section('routes.router');
        self::assertSame(SectionStatus::COMPLETE, $section?->status);
        $data = Data::arr($section->data);
        self::assertSame('gouveatech/router', $data['router']);
        self::assertSame(['customers.show', 'health'], Data::column($data, 'id', 'routes'));
        $show = Data::arr($data, 'routes', 0);
        self::assertSame('GET', $show['method']);
        self::assertSame('path_not_exposed_by_gouveatech_router_1', Data::marker($show, 'path')['reason']);
        self::assertSame('handler_not_exposed_by_gouveatech_router_1', Data::marker($show, 'handler')['reason']);
        self::assertSame('closure', Data::at($show, 'middlewares', 0, 'type'));
        self::assertSame([], Spy::$events);

        $this->expectException(InvalidConfigurationException::class);
        /** @phpstan-ignore argument.type */
        new StandaloneRouteCollector(['x' => new \stdClass()]);
    }

    public function testEventListenersAreDescribedWithoutBeingCalledOrResolved(): void
    {
        $registry = new ListenerRegistry();
        $registry->addListener(SyntheticOrderPlaced::class, static function (SyntheticOrderPlaced $event): void {
            Spy::$events[] = 'listener';
        }, 5);
        $registry->addListener(SyntheticOrderPlaced::class, new class () {
            public function __invoke(SyntheticOrderPlaced $event): void
            {
                Spy::$events[] = 'invokable listener';
            }
        });
        $registry->addServiceListener(SyntheticOrderPlaced::class, 'synthetic.mailer', 'onPlaced', -1);
        $snapshot = (new Introspector([new EventListenerCollector($registry)]))->snapshot();
        $event = Data::arr($snapshot->section('events')?->data, 'events', 0);
        self::assertSame(SyntheticOrderPlaced::class, $event['id']);
        self::assertCount(3, Data::arr($event, 'listeners'));
        $json = (new JsonExporter())->snapshot($snapshot);
        self::assertStringNotContainsString('CollectorsTest.php', $json);
        self::assertStringNotContainsString('\u0000', $json);
        self::assertStringContainsString('synthetic.mailer::onPlaced', $json);
        self::assertSame([], Spy::$events);
    }

    public function testAModuleWithInvalidMetadataIsReportedAsAFailedSectionNotAnEmptyOne(): void
    {
        $module = new class () implements Module {
            public function metadata(): \GouveaTech\Core\Module\ModuleMetadata
            {
                return new \GouveaTech\Core\Module\ModuleMetadata('synthetic.broken', '1.0.0', [], '^0.1');
            }

            public function configuration(): array
            {
                Spy::$events[] = 'configuration';

                return ['secret' => 'synthetic-module-secret'];
            }

            public function providers(): array
            {
                Spy::$events[] = 'providers';

                return [];
            }
        };
        $snapshot = (new Introspector([new ProviderCollector([], [$module])]))->snapshot();
        $section = $snapshot->section('providers');
        self::assertSame(SectionStatus::FAILED, $section?->status);
        self::assertNull($section->data);
        self::assertSame('collector_failed', $section->diagnostics[0]->code);
        self::assertTrue($snapshot->hasFailures());
        self::assertStringNotContainsString('synthetic-module-secret', (new JsonExporter())->snapshot($snapshot));
        self::assertSame([], Spy::$events);
    }

    private static function httpRouter(): HttpRouter
    {
        $psr17 = new Psr17Factory();

        return new HttpRouter(new ResponseFactory($psr17, $psr17), new ControllerResolver(new Container()));
    }
}

/** A synthetic event type. */
final class SyntheticOrderPlaced
{
}
