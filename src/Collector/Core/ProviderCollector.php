<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Collector\Core;

use GouveaTech\Core\Module\Module;
use GouveaTech\Core\Provider\ServiceProvider;
use GouveaTech\Introspection\Collector\CollectionContext;
use GouveaTech\Introspection\Collector\CollectorInterface;
use GouveaTech\Introspection\Exception\InvalidConfigurationException;
use GouveaTech\Introspection\Support\ClassNames;

/**
 * Service providers and modules the application hands over explicitly (Core's Application does not expose its
 * registries). Only the metadata methods of the Core contracts are called: ServiceProvider::id() and
 * dependencies(), and Module::metadata(). register(), boot(), shutdown(), Module::providers() and
 * Module::configuration() are never called, so no service is registered and no configuration value is read.
 */
final class ProviderCollector implements CollectorInterface
{
    /** @var list<ServiceProvider> */
    private readonly array $providers;

    /** @var list<Module> */
    private readonly array $modules;

    /**
     * @param iterable<ServiceProvider> $providers
     * @param iterable<Module> $modules
     */
    public function __construct(iterable $providers, iterable $modules = [], private readonly string $id = 'providers')
    {
        $list = [];
        foreach ($providers as $provider) {
            if (!$provider instanceof ServiceProvider) {
                throw new InvalidConfigurationException('The providers collector accepts ServiceProvider instances only.');
            }
            $list[] = $provider;
        }
        $moduleList = [];
        foreach ($modules as $module) {
            if (!$module instanceof Module) {
                throw new InvalidConfigurationException('The providers collector accepts Module instances only.');
            }
            $moduleList[] = $module;
        }
        $this->providers = $list;
        $this->modules = $moduleList;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function category(): string
    {
        return 'providers';
    }

    public function collect(CollectionContext $context): mixed
    {
        $providers = [];
        foreach ($this->providers as $provider) {
            $dependencies = array_map('strval', $provider->dependencies());
            sort($dependencies, SORT_STRING);
            $providers[] = ['id' => $provider->id(), 'class' => ClassNames::of($provider), 'dependencies' => $dependencies];
        }
        usort($providers, static fn (array $a, array $b): int => strcmp($a['id'], $b['id']));
        $modules = [];
        foreach ($this->modules as $module) {
            $metadata = $module->metadata();
            $dependencies = [];
            foreach ($metadata->dependencies as $dependency => $constraint) {
                $dependencies[] = ['id' => (string) $dependency, 'constraint' => $constraint];
            }
            usort($dependencies, static fn (array $a, array $b): int => strcmp($a['id'], $b['id']));
            $modules[] = [
                'id' => $metadata->id,
                'class' => ClassNames::of($module),
                'version' => $metadata->version,
                'core_constraint' => $metadata->coreConstraint,
                'dependencies' => $dependencies,
            ];
        }
        usort($modules, static fn (array $a, array $b): int => strcmp($a['id'], $b['id']));

        return ['providers' => $providers, 'modules' => $modules];
    }
}
