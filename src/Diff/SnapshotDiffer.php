<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Diff;

use GouveaTech\Introspection\Exception\CrossTenantSnapshotException;
use GouveaTech\Introspection\Exception\InvalidConfigurationException;
use GouveaTech\Introspection\Model\Diagnostic;
use GouveaTech\Introspection\Model\Section;
use GouveaTech\Introspection\Model\Snapshot;
use GouveaTech\Introspection\Support\Tree;

/**
 * Compares two snapshots structurally. Lists whose elements are maps with unique "id" values are compared by ID
 * (path segment [id]), other lists by position, maps by key. Section additions and removals, status changes and
 * diagnostic changes are reported too. Snapshots bound to different tenants are refused unless the caller opts in
 * explicitly. At most $maxChanges changes are kept; the diff says when more existed.
 */
final class SnapshotDiffer
{
    /** @var list<Change> */
    private array $changes = [];
    private int $found = 0;

    public function __construct(private readonly int $maxChanges = 10_000)
    {
        if ($maxChanges < 1 || $maxChanges > 1_000_000) {
            throw new InvalidConfigurationException('maxChanges must be between 1 and 1000000.');
        }
    }

    public function diff(Snapshot $before, Snapshot $after, bool $allowCrossTenant = false): SnapshotDiff
    {
        if ($before->context->tenant !== $after->context->tenant && !$allowCrossTenant) {
            throw new CrossTenantSnapshotException('The snapshots belong to different tenants; pass allowCrossTenant only when comparing them is authorized.');
        }
        $this->changes = [];
        $this->found = 0;
        try {
            $ids = array_unique([...array_keys($before->sections()), ...array_keys($after->sections())]);
            sort($ids, SORT_STRING);
            foreach ($ids as $id) {
                $a = $before->section($id);
                $b = $after->section($id);
                if ($a === null && $b !== null) {
                    $this->add(new Change($id, '', Change::ADDED, null, $b->toArray()));
                } elseif ($a !== null && $b === null) {
                    $this->add(new Change($id, '', Change::REMOVED, $a->toArray(), null));
                } elseif ($a !== null && $b !== null) {
                    $this->section($a, $b);
                }
            }

            return new SnapshotDiff($before->structuralHash(), $after->structuralHash(), $before->context, $after->context, $this->changes, $this->found > count($this->changes));
        } finally {
            $this->changes = [];
            $this->found = 0;
        }
    }

    private function section(Section $a, Section $b): void
    {
        if ($a->category !== $b->category) {
            $this->add(new Change($a->id, 'category', Change::CHANGED, $a->category, $b->category));
        }
        if ($a->status !== $b->status) {
            $this->add(new Change($a->id, 'status', Change::CHANGED, $a->status->value, $b->status->value));
        }
        $diagnostics = static fn (Section $s): array => array_map(static fn (Diagnostic $d): array => $d->toArray(), $s->diagnostics);
        if ($diagnostics($a) !== $diagnostics($b)) {
            $this->add(new Change($a->id, 'diagnostics', Change::CHANGED, $diagnostics($a), $diagnostics($b)));
        }
        $this->value($a->id, 'data', Tree::toPlain($a->data), Tree::toPlain($b->data));
    }

    private function value(string $section, string $path, mixed $a, mixed $b): void
    {
        if ($a === $b || Tree::canonicalJson($a) === Tree::canonicalJson($b)) {
            return;
        }
        if (!is_array($a) || !is_array($b) || isset($a['$status']) || isset($b['$status'])) {
            $this->add(new Change($section, $path, Change::CHANGED, $a, $b));

            return;
        }
        $keyedA = $a === [] ? [] : self::keyed($a);
        $keyedB = $b === [] ? [] : self::keyed($b);
        if ($keyedA !== null && $keyedB !== null) {
            $this->entries($section, $path, $keyedA, $keyedB, true);

            return;
        }
        if (array_is_list($a) !== array_is_list($b)) {
            $this->add(new Change($section, $path, Change::CHANGED, $a, $b));

            return;
        }
        $this->entries($section, $path, $a, $b, false);
    }

    /**
     * @param array<array-key, mixed> $a
     * @param array<array-key, mixed> $b
     */
    private function entries(string $section, string $path, array $a, array $b, bool $byId): void
    {
        $keys = array_keys($a);
        foreach (array_keys($b) as $key) {
            if (!array_key_exists($key, $a)) {
                $keys[] = $key;
            }
        }
        foreach ($keys as $key) {
            $child = $byId || is_int($key) ? $path . '[' . $key . ']' : $path . '.' . $key;
            if (!array_key_exists($key, $b)) {
                $this->add(new Change($section, $child, Change::REMOVED, $a[$key], null));
            } elseif (!array_key_exists($key, $a)) {
                $this->add(new Change($section, $child, Change::ADDED, null, $b[$key]));
            } else {
                $this->value($section, $child, $a[$key], $b[$key]);
            }
        }
    }

    /**
     * @param array<array-key, mixed> $list
     * @return array<string, mixed>|null the list indexed by unique "id", or null when it is not such a list
     */
    private static function keyed(array $list): ?array
    {
        if ($list === [] || !array_is_list($list)) {
            return null;
        }
        $indexed = [];
        foreach ($list as $item) {
            if (!is_array($item) || !isset($item['id']) || !(is_string($item['id']) || is_int($item['id']))) {
                return null;
            }
            $id = (string) $item['id'];
            if (isset($indexed[$id])) {
                return null;
            }
            $indexed[$id] = $item;
        }

        return $indexed;
    }

    private function add(Change $change): void
    {
        ++$this->found;
        if (count($this->changes) < $this->maxChanges) {
            $this->changes[] = $change;
        }
    }
}
