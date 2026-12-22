<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tenancy;

use GouveaTech\Introspection\Model\SnapshotContext;

final class FixedContextProvider implements ContextProviderInterface
{
    public function __construct(private readonly SnapshotContext $context = new SnapshotContext())
    {
    }

    public function context(): SnapshotContext
    {
        return $this->context;
    }
}
