<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Export;

use GouveaTech\Introspection\Diff\SnapshotDiff;
use GouveaTech\Introspection\Limits;
use GouveaTech\Introspection\Model\Snapshot;

/** Plain PHP arrays in the versioned snapshot and diff schemas, with the export limits applied. */
final class ArrayExporter
{
    public function __construct(private readonly Limits $limits = new Limits())
    {
    }

    /** @return array<string, mixed> */
    public function snapshot(Snapshot $snapshot): array
    {
        return DocumentBuilder::snapshot($snapshot, $this->limits);
    }

    /** @return array<string, mixed> */
    public function diff(SnapshotDiff $diff): array
    {
        return DocumentBuilder::diff($diff, $this->limits);
    }
}
