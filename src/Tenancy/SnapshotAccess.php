<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tenancy;

use GouveaTech\Introspection\Exception\CrossTenantSnapshotException;
use GouveaTech\Introspection\Model\Snapshot;

/**
 * Guards hand-overs of snapshots between tenants. A snapshot bound to tenant A is released to a reader in tenant B
 * (or to a reader without a tenant, or the other way round) only when the consumer passes an explicit authorization.
 * The package never stores or caches snapshots; this check is for the consumer's own hand-over points.
 */
final class SnapshotAccess
{
    private function __construct()
    {
    }

    /** @param string|null $readerTenant canonical tenant ID of the reader (TenantId::canonicalValue()) or null */
    public static function assertReadable(Snapshot $snapshot, ?string $readerTenant, bool $crossTenantAuthorized = false): void
    {
        if ($snapshot->context->tenant !== $readerTenant && !$crossTenantAuthorized) {
            throw new CrossTenantSnapshotException('This snapshot is bound to another tenant; sharing it needs explicit authorization.');
        }
    }
}
