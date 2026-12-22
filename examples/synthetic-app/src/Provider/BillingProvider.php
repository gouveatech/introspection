<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Examples\SyntheticApp\Provider;

use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Provider\ServiceProvider;
use GouveaTech\Introspection\Examples\SyntheticApp\Probe;

final class BillingProvider implements ServiceProvider
{
    public function id(): string
    {
        return 'synthetic.billing';
    }

    public function dependencies(): array
    {
        return ['synthetic.customers'];
    }

    public function register(Container $container, ConfigRepository $configuration): void
    {
        Probe::hit('provider:register');
    }

    public function boot(Application $application): void
    {
        Probe::hit('provider:boot');
    }

    public function shutdown(Application $application): void
    {
        Probe::hit('provider:shutdown');
    }
}
