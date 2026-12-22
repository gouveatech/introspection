<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tenancy;

use GouveaTech\Core\Container\Container;
use GouveaTech\Introspection\Model\SnapshotContext;
use GouveaTech\Multitenant\TenantScope;

/**
 * Binds each snapshot to the tenant active in the official TenantScope at the moment the snapshot is taken (per
 * Fiber, as TenantScope itself is), and records the type of the active Core execution scope when a container is
 * given. Without an active tenant the snapshot is bound to no tenant. Requires gouveatech/multitenant.
 */
final class TenantScopeContextProvider implements ContextProviderInterface
{
    public function __construct(
        private readonly TenantScope $tenants,
        private readonly string $label = 'application',
        private readonly ?Container $container = null,
    ) {
    }

    public function context(): SnapshotContext
    {
        return new SnapshotContext(
            $this->label,
            $this->tenants->current()?->tenantId()->canonicalValue(),
            $this->container?->currentScope()?->type->value,
        );
    }
}
