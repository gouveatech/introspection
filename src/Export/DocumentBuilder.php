<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Export;

use GouveaTech\Introspection\Diff\SnapshotDiff;
use GouveaTech\Introspection\Limits;
use GouveaTech\Introspection\Model\Section;
use GouveaTech\Introspection\Model\Snapshot;
use GouveaTech\Introspection\Model\Truncated;
use GouveaTech\Introspection\Normalization\Limiter;
use GouveaTech\Introspection\Support\Tree;
use GouveaTech\Introspection\Version;

/**
 * Builds the plain-array documents the exporters share, applying the export Limits to every section (elements, depth,
 * string bytes). The snapshot itself is never modified; its structural hash is always the hash of the full snapshot.
 *
 * @internal
 */
final class DocumentBuilder
{
    private function __construct()
    {
    }

    /** @return array<string, mixed> */
    public static function snapshot(Snapshot $snapshot, Limits $limits): array
    {
        $limiter = new Limiter($limits);
        $document = $snapshot->toArray();
        $truncated = false;
        $document['sections'] = array_values(array_map(static function (Section $section) use ($limiter, &$truncated): array {
            $plain = $section->toArray();
            if ($section->data !== null) {
                $limited = Tree::toPlain($limiter->apply($section->data));
                $truncated = $truncated || Tree::canonicalJson($limited) !== Tree::canonicalJson($plain['data']);
                $plain['data'] = $limited;
            }

            return $plain;
        }, $snapshot->sections()));
        // True when the export limits cut something the snapshot still holds (stricter than the collection limits).
        $document['truncated'] = $truncated;

        return $document;
    }

    /** @return array<string, mixed> */
    public static function diff(SnapshotDiff $diff, Limits $limits): array
    {
        $limiter = new Limiter($limits);
        $document = $diff->toArray();
        $changes = [];
        foreach ($diff->changes as $index => $change) {
            if ($index >= $limits->maxElements) {
                break;
            }
            $plain = $change->toArray();
            foreach (['before', 'after'] as $side) {
                if (array_key_exists($side, $plain)) {
                    $plain[$side] = Tree::toPlain($limiter->apply($plain[$side]));
                }
            }
            $changes[] = $plain;
        }
        $omitted = count($diff->changes) - count($changes);
        $document['changes'] = $changes;
        $document['truncated'] = $diff->truncated || $omitted > 0;
        if ($omitted > 0) {
            $document['omitted_changes'] = $omitted;
        }

        return $document;
    }

    /**
     * Keeps a JSON document within maxOutputBytes by replacing whole entries of $listKey, from the last one, with
     * explicit truncation stubs.
     *
     * @param array<string, mixed> $document
     */
    public static function encodeWithin(array $document, string $listKey, Limits $limits, int $flags): string
    {
        $json = self::encode($document, $flags);
        if (strlen($json) <= $limits->maxOutputBytes) {
            return $json;
        }
        $document['truncated'] = true;
        /** @var list<array<string, mixed>> $items */
        $items = $document[$listKey];
        // The largest items are reduced first, so as many items as possible stay whole. A failed section (no data)
        // is never stubbed: its diagnostics say why it failed and must survive.
        $sizes = [];
        foreach ($items as $index => $item) {
            if ($listKey === 'sections' && ($item['data'] ?? null) === null) {
                continue;
            }
            $sizes[$index] = strlen(self::encode($item, $flags));
        }
        uksort($sizes, static fn (int $a, int $b): int => [$sizes[$b], $a] <=> [$sizes[$a], $b]);
        foreach ($sizes as $index => $original) {
            $items[$index] = self::stub($items[$index], $original, $listKey);
            $document[$listKey] = $items;
            $json = self::encode($document, $flags);
            if (strlen($json) <= $limits->maxOutputBytes) {
                return $json;
            }
        }
        $document[$listKey] = [(new Truncated('max_output_bytes', count($items)))->toArray()];

        return self::encode($document, $flags);
    }

    /** @param array<string, mixed> $value */
    private static function encode(array $value, int $flags): string
    {
        return json_encode($value, $flags | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private static function stub(array $item, int $bytes, string $listKey): array
    {
        $marker = (new Truncated('max_output_bytes', $bytes))->toArray();
        if ($listKey === 'sections') {
            return ['id' => $item['id'] ?? null, 'category' => $item['category'] ?? null, 'status' => $item['status'] ?? null, 'data' => $marker, 'diagnostics' => $item['diagnostics'] ?? []];
        }

        return ['section' => $item['section'] ?? null, 'path' => $item['path'] ?? null, 'type' => $item['type'] ?? null, 'value' => $marker];
    }

    public static function header(): string
    {
        return Version::PACKAGE_NAME . ' ' . Version::PACKAGE;
    }
}
