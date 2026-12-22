<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Examples\SyntheticApp\Module;

use GouveaTech\Core\Module\Module;
use GouveaTech\Core\Module\ModuleMetadata;
use GouveaTech\Introspection\Examples\SyntheticApp\Probe;
use GouveaTech\Introspection\Examples\SyntheticApp\Provider\BillingProvider;

final class BillingModule implements Module
{
    public function metadata(): ModuleMetadata
    {
        return new ModuleMetadata('synthetic.billing', '1.2.0', ['synthetic.customers' => '^1.0.0'], '^0.1.0');
    }

    public function configuration(): array
    {
        Probe::hit('module:configuration');

        return ['billing' => ['gateway_secret' => 'synthetic-secret-never-collected']];
    }

    public function providers(): array
    {
        Probe::hit('module:providers');

        return [new BillingProvider()];
    }
}
