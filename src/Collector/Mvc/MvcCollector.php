<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Collector\Mvc;

use FilesystemIterator;
use GouveaTech\Core\Container\Container;
use GouveaTech\Http\Routing\ControllerAction;
use GouveaTech\Http\Routing\Router;
use GouveaTech\Introspection\Collector\CollectionContext;
use GouveaTech\Introspection\Collector\CollectorInterface;
use GouveaTech\Introspection\Exception\InvalidConfigurationException;
use GouveaTech\Introspection\Model\Diagnostic;
use GouveaTech\Introspection\Model\Truncated;
use GouveaTech\Introspection\Model\Unavailable;
use GouveaTech\Introspection\Support\ClassNames;
use GouveaTech\Mvc\View\MvcConfiguration;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * MVC metadata from the application's MvcConfiguration (gouveatech/mvc): view roots, logical view names, default
 * layout, not-found view, template depth and registered components; and, when the HTTP router and the container are
 * given, the controllers and actions that routes point at.
 *
 * Views are found by listing *.php file names beneath the configured roots: no template is opened, included or
 * rendered, symbolic links are not followed out of a root, and template contents are never collected. Controllers
 * are taken only from routes (never by scanning directories) and described by reflection without being constructed.
 */
final class MvcCollector implements CollectorInterface
{
    private const VIEW_NAME = '/^[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*$/D';

    public function __construct(
        private readonly MvcConfiguration $configuration,
        private readonly ?Router $router = null,
        private readonly ?Container $container = null,
        private readonly string $id = 'mvc',
        private readonly int $maxViews = 2000,
        private readonly int $maxViewDepth = 16,
    ) {
        if ($maxViews < 1 || $maxViews > 100_000 || $maxViewDepth < 1 || $maxViewDepth > 64) {
            throw new InvalidConfigurationException('View listing limits must be positive and bounded.');
        }
    }

    public function id(): string
    {
        return $this->id;
    }

    public function category(): string
    {
        return 'mvc';
    }

    public function collect(CollectionContext $context): mixed
    {
        [$roots, $views] = $this->views($context);
        $names = [];
        foreach ($views as $view) {
            if (is_array($view)) {
                $names[\GouveaTech\Introspection\Support\Values::string($view['id'])] = true;
            }
        }
        $components = [];
        foreach ($this->configuration->components as $name => $component) {
            $components[] = ['id' => (string) $name, 'class' => ClassNames::of($component)];
        }
        usort($components, static fn (array $a, array $b): int => strcmp($a['id'], $b['id']));

        return [
            'view_roots' => $roots,
            'views' => $views,
            'default_layout' => $this->configuration->defaultLayout === null ? null : ['id' => $this->configuration->defaultLayout, 'found' => isset($names[$this->configuration->defaultLayout])],
            'not_found_view' => $this->configuration->notFoundView === null ? null : ['id' => $this->configuration->notFoundView, 'found' => isset($names[$this->configuration->notFoundView])],
            'max_template_depth' => $this->configuration->maxTemplateDepth,
            'components' => $components,
            'controllers' => $this->controllers($context),
            'template_contents' => new Unavailable('template_contents_are_never_collected'),
        ];
    }

    /** @return array{list<array<string, mixed>>, list<mixed>} */
    private function views(CollectionContext $context): array
    {
        $roots = [];
        $views = [];
        $seen = [];
        $total = 0;
        foreach (array_values($this->configuration->viewDirectories) as $index => $directory) {
            $real = realpath($directory);
            $roots[] = ['position' => $index, 'path' => $context->paths->display($directory), 'exists' => $real !== false && is_dir($real)];
            if ($real === false || !is_dir($real)) {
                $context->report(Diagnostic::warning('view_root_missing', "View root #{$index} does not exist."));
                continue;
            }
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_FILEINFO),
                RecursiveIteratorIterator::LEAVES_ONLY,
            );
            $iterator->setMaxDepth($this->maxViewDepth);
            $found = [];
            foreach ($iterator as $file) {
                if (!$file instanceof SplFileInfo || !$file->isFile() || $file->isLink() || strtolower($file->getExtension()) !== 'php') {
                    continue;
                }
                $relative = substr(str_replace('\\', '/', $file->getPathname()), strlen(str_replace('\\', '/', $real)) + 1);
                $name = str_replace('/', '.', substr($relative, 0, -4));
                if (preg_match(self::VIEW_NAME, $name) !== 1 || strlen($name) > 255) {
                    continue;
                }
                $found[] = $name;
            }
            sort($found, SORT_STRING);
            foreach ($found as $name) {
                ++$total;
                if (count($views) >= $this->maxViews) {
                    continue;
                }
                $views[] = ['id' => $name, 'root' => $index, 'shadowed_by_earlier_root' => isset($seen[$name])];
                $seen[$name] = true;
            }
        }
        if ($total > count($views)) {
            $views[] = new Truncated('max_views', $total - count($views));
            $context->report(Diagnostic::warning('views_truncated', 'More view files exist than the configured listing limit.'));
        }

        return [$roots, $views];
    }

    private function controllers(CollectionContext $context): mixed
    {
        if ($this->router === null) {
            return new Unavailable('no_http_router_given');
        }
        $entries = $this->container?->inspect() ?? [];
        $byService = [];
        foreach ($this->router->routes() as $route) {
            if ($route->handler instanceof ControllerAction) {
                $byService[$route->handler->serviceId][$route->handler->method][] = $route->method . ' ' . $route->path;
            }
        }
        ksort($byService, SORT_STRING);
        $controllers = [];
        foreach ($byService as $service => $actions) {
            $class = $this->resolveClass((string) $service, $entries);
            $methods = is_string($class) ? $context->reader()->publicMethods($class) : null;
            $byName = [];
            if (is_array($methods)) {
                foreach ($methods as $method) {
                    $byName[\GouveaTech\Introspection\Support\Values::string($method['id'] ?? null)] = $method;
                }
            }
            ksort($actions, SORT_STRING);
            $list = [];
            foreach ($actions as $method => $routes) {
                sort($routes, SORT_STRING);
                $described = $byName[$method] ?? null;
                $list[] = [
                    'id' => (string) $method,
                    'routes' => $routes,
                    'declared' => is_array($methods) ? $described !== null : new Unavailable('controller_class_not_described'),
                    'parameters' => $described['parameters'] ?? null,
                    'return_type' => $described['return_type'] ?? null,
                ];
            }
            $controllers[] = [
                'id' => (string) $service,
                'class' => $class,
                'class_metadata' => is_string($class) ? $context->describeClass($class) : null,
                'actions' => $list,
            ];
        }

        return $controllers;
    }

    /**
     * The controller class behind a container service ID, from Container::inspect() (aliases followed).
     *
     * @param array<string, array{kind: string, lifetime: string, target: ?string, parameter_names: list<string>}> $entries
     */
    private function resolveClass(string $service, array $entries): string|Unavailable
    {
        if ($this->container === null) {
            return ClassNames::isValid($service) ? $service : new Unavailable('no_container_given');
        }
        for ($hops = 0; $hops < 32; ++$hops) {
            $entry = $entries[$service] ?? null;
            if ($entry === null) {
                return new Unavailable('controller_service_not_registered');
            }
            if ($entry['kind'] === 'alias' && $entry['target'] !== null) {
                $service = $entry['target'];
                continue;
            }
            if ($entry['kind'] === 'class' && $entry['target'] !== null) {
                return $entry['target'];
            }

            return new Unavailable('controller_class_not_exposed_for_' . $entry['kind'] . '_entries');
        }

        return new Unavailable('alias_chain_too_long');
    }
}
