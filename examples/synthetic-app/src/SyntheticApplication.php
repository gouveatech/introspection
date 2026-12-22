<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Examples\SyntheticApp;

use GouveaTech\Console\CommandDefinition;
use GouveaTech\Console\CommandInterface;
use GouveaTech\Console\CommandRegistry;
use GouveaTech\Console\OptionDefinition;
use GouveaTech\Console\ValueType;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Container\Lifetime;
use GouveaTech\DataLayer\Connection;
use GouveaTech\Events\ListenerRegistry;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Routing\ControllerAction;
use GouveaTech\Http\Routing\ControllerResolver;
use GouveaTech\Http\Routing\RouteGroup;
use GouveaTech\Http\Routing\Router;
use GouveaTech\Introspection\Collector\Console\ConsoleCommandCollector;
use GouveaTech\Introspection\Collector\Core\ContainerCollector;
use GouveaTech\Introspection\Collector\Core\ProviderCollector;
use GouveaTech\Introspection\Collector\Database\SchemaCollector;
use GouveaTech\Introspection\Collector\Events\EventListenerCollector;
use GouveaTech\Introspection\Collector\Http\HttpRouteCollector;
use GouveaTech\Introspection\Collector\Mvc\MvcCollector;
use GouveaTech\Introspection\Collector\Php\ClassCollector;
use GouveaTech\Introspection\Examples\SyntheticApp\Contract\CustomerRepository;
use GouveaTech\Introspection\Examples\SyntheticApp\Event\CustomerRegistered;
use GouveaTech\Introspection\Examples\SyntheticApp\Http\Controller\CustomerController;
use GouveaTech\Introspection\Examples\SyntheticApp\Http\Middleware\RequireLogin;
use GouveaTech\Introspection\Examples\SyntheticApp\Http\Middleware\RequirePermission;
use GouveaTech\Introspection\Examples\SyntheticApp\Module\BillingModule;
use GouveaTech\Introspection\Examples\SyntheticApp\Provider\BillingProvider;
use GouveaTech\Introspection\Examples\SyntheticApp\Service\CustomerStatus;
use GouveaTech\Introspection\Examples\SyntheticApp\Service\InMemoryCustomerRepository;
use GouveaTech\Introspection\Examples\SyntheticApp\Service\InvoiceNumberer;
use GouveaTech\Introspection\Examples\SyntheticApp\View\BadgeComponent;
use GouveaTech\Introspection\Introspector;
use GouveaTech\Introspection\Limits;
use GouveaTech\Introspection\Redaction\RedactionPolicy;
use GouveaTech\Introspection\Reflection\ClassLoadingPolicy;
use GouveaTech\Introspection\Support\PathPolicy;
use GouveaTech\Introspection\Tenancy\TenantScopeContextProvider;
use GouveaTech\Multitenant\InMemoryTenantRegistry;
use GouveaTech\Multitenant\Tenant;
use GouveaTech\Multitenant\TenantContext;
use GouveaTech\Multitenant\TenantId;
use GouveaTech\Multitenant\TenantScope;
use GouveaTech\Mvc\View\MvcConfiguration;
use Nyholm\Psr7\Factory\Psr17Factory;

/**
 * A small synthetic application wired with the official packages: container, HTTP routes with controllers and
 * middlewares, MVC views and a component, console commands, event listeners, a service provider, a module and two
 * synthetic tenants. All names and values are fictitious. Wiring it runs application code (constructing middlewares
 * and services that the application itself registers); the Probe is reset afterwards, so the proofs only see what
 * introspection would run.
 */
final class SyntheticApplication
{
    public readonly Container $container;
    public readonly Router $router;
    public readonly MvcConfiguration $mvc;
    public readonly CommandRegistry $commands;
    public readonly ListenerRegistry $listeners;
    public readonly TenantScope $tenants;
    public readonly InMemoryTenantRegistry $tenantRegistry;
    public readonly string $root;

    public function __construct()
    {
        $this->root = dirname(__DIR__);
        $this->container = self::container();
        $psr17 = new Psr17Factory();
        $this->router = new Router(new ResponseFactory($psr17, $psr17), new ControllerResolver($this->container));
        $this->routes();
        $this->mvc = new MvcConfiguration([$this->root . '/views'], 'layouts.main', 'errors.not-found', 32, ['badge' => new BadgeComponent()]);
        $this->commands = self::commands();
        $this->listeners = new ListenerRegistry();
        $this->listeners->addListener(CustomerRegistered::class, static function (CustomerRegistered $event): void {
            Probe::hit('listener:CustomerRegistered');
        }, 10);
        $this->listeners->addServiceListener(CustomerRegistered::class, InvoiceNumberer::class, 'onCustomerRegistered');
        $this->tenants = new TenantScope();
        $this->tenantRegistry = new InMemoryTenantRegistry([new Tenant(TenantId::fromText('tenant-alpha')), new Tenant(TenantId::fromText('tenant-beta'))]);
        Probe::reset();
    }

    /**
     * The introspector over every part of the application; schema collection only when a connection is given.
     *
     * @param list<string> $schemas
     * @param (callable(): \DateTimeImmutable)|null $clock fixed clock for reproducible documentation
     */
    public function introspector(?Connection $database = null, array $schemas = ['main'], ClassLoadingPolicy $loading = ClassLoadingPolicy::AUTOLOAD, ?Limits $limits = null, ?callable $clock = null): Introspector
    {
        $collectors = [
            new ContainerCollector($this->container),
            new ProviderCollector([new BillingProvider()], [new BillingModule()]),
            new HttpRouteCollector($this->router, 'routes.http', [RequireLogin::class], [RequirePermission::class]),
            new MvcCollector($this->mvc, $this->router, $this->container),
            new ConsoleCommandCollector($this->commands),
            new EventListenerCollector($this->listeners),
            new ClassCollector([CustomerController::class, InMemoryCustomerRepository::class, CustomerRepository::class, CustomerStatus::class]),
        ];
        if ($database !== null) {
            $collectors[] = new SchemaCollector($database, $schemas);
        }
        Probe::reset();

        return new Introspector(
            $collectors,
            new RedactionPolicy(),
            $limits ?? new Limits(),
            new TenantScopeContextProvider($this->tenants, 'synthetic-app', $this->container),
            $loading,
            new PathPolicy($this->root),
            $clock,
        );
    }

    /**
     * Runs $operation with the synthetic tenant active.
     *
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    public function asTenant(string $tenant, callable $operation): mixed
    {
        $context = new TenantContext($this->tenantRegistry->findById(TenantId::fromText($tenant)) ?? throw new \LogicException('Unknown synthetic tenant.'));

        return $this->tenants->run($context, static fn (): mixed => $operation());
    }

    private static function container(): Container
    {
        $container = new Container();
        $container->bind(CustomerRepository::class, InMemoryCustomerRepository::class, Lifetime::SINGLETON);
        $container->autowire(CustomerController::class, Lifetime::TRANSIENT);
        $container->factory(InvoiceNumberer::class, static function (): InvoiceNumberer {
            Probe::hit('factory:InvoiceNumberer');

            return new InvoiceNumberer('INV');
        }, Lifetime::SCOPED);
        $container->instance('synthetic.settings', ['currency' => 'BRL', 'gateway_password' => 'synthetic-password-never-collected']);
        $container->alias('customers', CustomerRepository::class);
        $container->bind(InvoiceNumberer::class . '.manual', InvoiceNumberer::class, Lifetime::TRANSIENT, ['prefix' => 'synthetic-secret-parameter']);

        return $container;
    }

    private function routes(): void
    {
        $this->router->get('/health', static function (): never {
            Probe::hit('handler:health');

            throw new \LogicException('never called by introspection');
        })->name('health');
        $this->router->group('/customers', static function (RouteGroup $group): void {
            $group->get('', new ControllerAction(CustomerController::class, 'index'))->name('index');
            $group->get('/{id}', new ControllerAction(CustomerController::class, 'show'))->whereNumber('id')->name('show');
            $group->delete('/{id}', new ControllerAction(CustomerController::class, 'destroy'))
                ->whereNumber('id')
                ->middleware(new RequirePermission('customers.delete'))
                ->name('destroy');
        }, [new RequireLogin()], 'customers');
    }

    private static function commands(): CommandRegistry
    {
        $commands = new CommandRegistry();
        $commands->register(
            new CommandDefinition('billing:charge', 'Charge the synthetic customers.', [], [
                new OptionDefinition('currency', ValueType::STRING, null, false, false, 'BRL', 'Currency code.'),
                new OptionDefinition('gateway-token', ValueType::STRING, null, false, false, 'tok_synthetic_should_not_leak', 'Gateway token.', true),
            ]),
            static function (): CommandInterface {
                Probe::hit('command:factory');

                throw new \LogicException('never called by introspection');
            },
        );

        return $commands;
    }
}
