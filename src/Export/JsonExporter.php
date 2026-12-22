<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Export;

use GouveaTech\Introspection\Diff\SnapshotDiff;
use GouveaTech\Introspection\Limits;
use GouveaTech\Introspection\Model\Snapshot;

/**
 * JSON documents in the schemas gouveatech.introspection.snapshot v1 and gouveatech.introspection.diff v1 (see
 * resources/schema). The output never exceeds maxOutputBytes: past it, whole sections (or changes) are replaced by
 * explicit truncation stubs from the end and the top-level "truncated" flag is true.
 */
final class JsonExporter
{
    public function __construct(
        private readonly Limits $limits = new Limits(),
        private readonly bool $pretty = true,
    ) {
    }

    public function snapshot(Snapshot $snapshot): string
    {
        return DocumentBuilder::encodeWithin(DocumentBuilder::snapshot($snapshot, $this->limits), 'sections', $this->limits, $this->pretty ? JSON_PRETTY_PRINT : 0);
    }

    public function diff(SnapshotDiff $diff): string
    {
        return DocumentBuilder::encodeWithin(DocumentBuilder::diff($diff, $this->limits), 'changes', $this->limits, $this->pretty ? JSON_PRETTY_PRINT : 0);
    }
}
