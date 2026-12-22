<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Console;

use GouveaTech\Introspection\Diff\SnapshotDiff;
use GouveaTech\Introspection\Export\AgentContextExporter;
use GouveaTech\Introspection\Export\JsonExporter;
use GouveaTech\Introspection\Export\MarkdownExporter;
use GouveaTech\Introspection\Limits;
use GouveaTech\Introspection\Model\Snapshot;

/** @internal */
final class OutputFormat
{
    private function __construct()
    {
    }

    public static function valid(mixed $format): bool
    {
        return in_array($format, ['markdown', 'json', 'context'], true);
    }

    public static function render(string $format, Snapshot|SnapshotDiff $document, Limits $limits): string
    {
        $exporter = match ($format) {
            'json' => new JsonExporter($limits),
            'context' => new AgentContextExporter($limits),
            default => new MarkdownExporter($limits),
        };

        return $document instanceof Snapshot ? $exporter->snapshot($document) : $exporter->diff($document);
    }
}
