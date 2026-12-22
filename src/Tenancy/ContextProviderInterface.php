<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tenancy;

use GouveaTech\Introspection\Model\SnapshotContext;

/** Supplies the context (label, tenant binding, execution scope type) at the moment a snapshot is taken. */
interface ContextProviderInterface
{
    public function context(): SnapshotContext;
}
