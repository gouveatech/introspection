<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Collector\Http;

use GouveaTech\Http\Routing\ControllerAction;
use GouveaTech\Http\Routing\Router;
use GouveaTech\Introspection\Collector\CollectionContext;
use GouveaTech\Introspection\Collector\CollectorInterface;
use GouveaTech\Introspection\Model\Unavailable;
use GouveaTech\Introspection\Reflection\CallableDescriber;
use GouveaTech\Introspection\Support\ClassNames;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Routes of the official HTTP router (gouveatech/http), read through Router::routes() and the public accessors of
 * Route: method, path, name, parameters, constraints, handler, middlewares and registration order. No handler,
 * controller or middleware is called.
 *
 * Authentication and authorization are reported as declared metadata only: a route is marked when one of its
 * middlewares is a known authentication or authorization middleware class. That shows what was declared, not what
 * is enforced; the required permission of AuthorizationMiddleware is private and reported as unavailable. Groups are
 * flattened into the path, prefix and middleware list at registration and are not recoverable; middlewares added to
 * the HTTP kernel queue are not exposed by the router.
 */
final class HttpRouteCollector implements CollectorInterface
{
    public const AUTHENTICATION_MIDDLEWARES = ['GouveaTech\\Authentication\\Http\\AuthenticationMiddleware'];
    public const AUTHORIZATION_MIDDLEWARES = ['GouveaTech\\Authorization\\Http\\AuthorizationMiddleware'];

    private const CONSTRAINT_PREFIX = '~(*LIMIT_MATCH=10000)(*LIMIT_DEPTH=1000)\\A(?:';
    private const CONSTRAINT_SUFFIX = ')\\z~u';

    /**
     * @param list<string> $authenticationMiddlewares extra class names that count as declared authentication
     * @param list<string> $authorizationMiddlewares extra class names that count as declared authorization
     */
    public function __construct(
        private readonly Router $router,
        private readonly string $id = 'routes.http',
        private readonly array $authenticationMiddlewares = [],
        private readonly array $authorizationMiddlewares = [],
    ) {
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
        $authentication = [...self::AUTHENTICATION_MIDDLEWARES, ...$this->authenticationMiddlewares];
        $authorization = [...self::AUTHORIZATION_MIDDLEWARES, ...$this->authorizationMiddlewares];
        $routes = [];
        foreach ($this->router->routes() as $route) {
            $constraints = $route->constraints();
            $parameters = [];
            foreach ($route->parameterNames() as $name) {
                $parameters[] = ['id' => $name, 'constraint' => isset($constraints[$name]) ? self::pattern($constraints[$name]) : null];
            }
            $middlewares = [];
            $declaresAuthentication = false;
            $declaresAuthorization = false;
            foreach ($route->middlewares() as $position => $middleware) {
                $class = ClassNames::of($middleware);
                $middlewares[] = ['position' => $position, 'class' => $class];
                $declaresAuthentication = $declaresAuthentication || self::isA($middleware, $authentication);
                $declaresAuthorization = $declaresAuthorization || self::isA($middleware, $authorization);
            }
            $handler = $route->handler;
            $routes[] = [
                'id' => $route->method . ' ' . $route->path,
                'method' => $route->method,
                'path' => $route->path,
                'name' => $route->routeName(),
                'parameters' => $parameters,
                'handler' => $handler instanceof ControllerAction
                    ? ['type' => 'controller_action', 'service' => $handler->serviceId, 'method' => $handler->method]
                    : ($handler instanceof RequestHandlerInterface ? ['type' => 'request_handler', 'class' => ClassNames::of($handler)] : $callables->describe($handler)),
                'middlewares' => $middlewares,
                'security' => [
                    'evidence' => 'declared_metadata_only',
                    'authentication_middleware' => $declaresAuthentication ? 'declared' : 'not_declared',
                    'authorization_middleware' => $declaresAuthorization ? 'declared' : 'not_declared',
                    'required_permission' => $declaresAuthorization ? new Unavailable('required_permission_not_exposed_by_the_middleware') : null,
                ],
                'group' => new Unavailable('groups_are_flattened_at_registration'),
                'registration_order' => $route->registrationOrder,
            ];
        }
        usort($routes, static fn (array $a, array $b): int => $a['registration_order'] <=> $b['registration_order']);

        return [
            'router' => 'gouveatech/http',
            'route_count' => count($routes),
            'routes' => $routes,
            'kernel_middlewares' => new Unavailable('kernel_middleware_queue_is_not_exposed_by_the_router'),
        ];
    }

    /** @param list<string> $classes */
    private static function isA(object $middleware, array $classes): bool
    {
        foreach ($classes as $class) {
            if ($middleware instanceof $class) {
                return true;
            }
        }

        return false;
    }

    private static function pattern(string $compiled): string
    {
        if (str_starts_with($compiled, self::CONSTRAINT_PREFIX) && str_ends_with($compiled, self::CONSTRAINT_SUFFIX)) {
            return substr($compiled, strlen(self::CONSTRAINT_PREFIX), -strlen(self::CONSTRAINT_SUFFIX));
        }

        return $compiled;
    }
}
