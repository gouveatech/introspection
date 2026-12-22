<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Collector\Router;

use GouveaTech\Introspection\Collector\CollectionContext;
use GouveaTech\Introspection\Collector\CollectorInterface;
use GouveaTech\Introspection\Exception\InvalidConfigurationException;
use GouveaTech\Introspection\Model\Unavailable;
use GouveaTech\Introspection\Reflection\CallableDescriber;
use GouveaTech\Router\Route;

/**
 * Routes of the standalone router (gouveatech/router 1.x). Its Router does not list its routes and Route exposes only
 * method() and middlewares() publicly, so the application hands over the Route objects it registered, under labels
 * of its choosing. Path, name, parameters, constraints and handler are not exposed by that contract and are reported
 * as unavailable; they are not recovered by reading private properties. match() and invoke() are never called.
 */
final class StandaloneRouteCollector implements CollectorInterface
{
    /** @var array<string, Route> */
    private readonly array $routes;

    /** @param array<string, Route> $routes label => route, as returned by get()/post()/... */
    public function __construct(array $routes, private readonly string $id = 'routes.router')
    {
        foreach ($routes as $label => $route) {
            if (!is_string($label) || $label === '' || !$route instanceof Route) {
                throw new InvalidConfigurationException('Standalone routes must be given as label => Route.');
            }
        }
        ksort($routes, SORT_STRING);
        $this->routes = $routes;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function category(): string
    {
        return 'routes';
    }

    public function collect(CollectionContext $context): mixed
    {
        $callables = new CallableDescriber($context->reader());
        $routes = [];
        foreach ($this->routes as $label => $route) {
            $middlewares = [];
            foreach ($route->middlewares() as $position => $middleware) {
                $middlewares[] = ['position' => $position] + $callables->describe($middleware);
            }
            $routes[] = [
                'id' => $label,
                'method' => $route->method(),
                'path' => new Unavailable('path_not_exposed_by_gouveatech_router_1'),
                'name' => new Unavailable('name_not_exposed_by_gouveatech_router_1'),
                'parameters' => new Unavailable('parameters_not_exposed_by_gouveatech_router_1'),
                'handler' => new Unavailable('handler_not_exposed_by_gouveatech_router_1'),
                'middlewares' => $middlewares,
                'security' => ['evidence' => 'declared_metadata_only', 'authentication_middleware' => new Unavailable('not_derivable_from_router_1_middlewares'), 'authorization_middleware' => new Unavailable('not_derivable_from_router_1_middlewares')],
            ];
        }

        return ['router' => 'gouveatech/router', 'route_count' => count($routes), 'routes' => $routes];
    }
}
