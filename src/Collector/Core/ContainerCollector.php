<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Collector\Core;

use GouveaTech\Core\Container\Container;
use GouveaTech\Introspection\Collector\CollectionContext;
use GouveaTech\Introspection\Collector\CollectorInterface;
use GouveaTech\Introspection\Model\Diagnostic;
use GouveaTech\Introspection\Model\Unavailable;

/**
 * Container entries from the public Container::inspect() contract of gouveatech/core: ID, kind (class, factory,
 * instance, alias), lifetime, target class and the names of explicit parameters. Nothing is resolved, no factory
 * runs, nothing is autowired; container internals are not read by reflection.
 *
 * For class entries the target class is described by reflection (interfaces and declared constructor dependencies)
 * when the loading policy allows. Factory return types, the class of registered instances and parameter values are
 * not exposed by the Core contract and are reported as unavailable.
 */
final class ContainerCollector implements CollectorInterface
{
    public function __construct(
        private readonly Container $container,
        private readonly string $id = 'container',
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function category(): string
    {
        return 'container';
    }

    public function collect(CollectionContext $context): mixed
    {
        $reader = $context->reader();
        $services = [];
        $entries = $this->container->inspect();
        foreach ($entries as $id => $entry) {
            $service = [
                'id' => (string) $id,
                'kind' => $entry['kind'],
                'lifetime' => $entry['kind'] === 'alias' ? null : $entry['lifetime'],
                'id_is_interface' => $reader->exists((string) $id) && interface_exists((string) $id, false),
                'parameter_names' => $entry['parameter_names'],
                'parameter_values' => $entry['parameter_names'] === [] ? null : new Unavailable('parameter_values_never_collected'),
            ];
            switch ($entry['kind']) {
                case 'alias':
                    $service['alias_of'] = $entry['target'];
                    break;
                case 'class':
                    $target = (string) $entry['target'];
                    $service['class'] = $target;
                    $described = $context->describeClass($target);
                    $service['interfaces'] = is_array($described) ? $described['interfaces'] : $described;
                    $service['dependencies'] = $reader->constructorParameters($target);
                    break;
                case 'factory':
                    $service['class'] = new Unavailable('factory_return_type_not_exposed_by_core');
                    $service['dependencies'] = new Unavailable('factory_dependencies_not_exposed_by_core');
                    break;
                case 'instance':
                    $service['class'] = new Unavailable('instance_class_not_exposed_by_core');
                    break;
                default:
                    $service['class'] = new Unavailable('unknown_entry_kind');
            }
            $services[] = $service;
        }
        if ($entries !== [] && $reader->loadingPolicy() === \GouveaTech\Introspection\Reflection\ClassLoadingPolicy::LOADED_ONLY) {
            $context->report(Diagnostic::info('autoload_disabled', 'Classes that were not already loaded are reported as unavailable.'));
        }
        // The active execution scope is runtime state, not structure: it is recorded in the snapshot context (type
        // only, outside the structural hash) by TenantScopeContextProvider, never in the section data.
        return [
            'frozen' => $this->container->isFrozen(),
            'service_count' => count($services),
            'services' => $services,
            'providers' => new Unavailable('providers_are_not_exposed_by_the_container_use_the_providers_collector'),
        ];
    }
}
