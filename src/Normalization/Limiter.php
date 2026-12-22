<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Normalization;

use GouveaTech\Introspection\Limits;
use GouveaTech\Introspection\Model\Truncated;

/**
 * Applies Limits to a redacted tree. Long strings become Truncated markers with a preview; collections longer than
 * maxElements keep their first elements and end with a Truncated marker (lists) or a "$truncated" entry (maps);
 * subtrees deeper than maxDepth become a Truncated marker. Order is preserved, so the result is deterministic.
 */
final class Limiter
{
    public function __construct(private readonly Limits $limits)
    {
    }

    public function apply(mixed $tree): mixed
    {
        return $this->walk($tree, 1);
    }

    private function walk(mixed $value, int $depth): mixed
    {
        if (is_string($value)) {
            return $this->string($value);
        }
        if ($value instanceof Truncated && $value->preview !== null && strlen($value->preview) > $this->limits->maxStringBytes) {
            $preview = Text::cut($value->preview, $this->limits->maxStringBytes);

            return new Truncated($value->limit, $value->omitted + strlen($value->preview) - strlen($preview), $preview);
        }
        if (!is_array($value)) {
            return $value;
        }
        if ($depth >= $this->limits->maxDepth) {
            return new Truncated('max_depth', self::countLeaves($value));
        }
        $isList = array_is_list($value);
        $existing = null;
        if (!$isList && isset($value['$truncated']) && $value['$truncated'] instanceof Truncated) {
            $existing = $value['$truncated'];
            unset($value['$truncated']);
        }
        $result = [];
        $kept = 0;
        $omitted = 0;
        foreach ($value as $key => $item) {
            if ($kept >= $this->limits->maxElements) {
                ++$omitted;
                continue;
            }
            $result[$key] = $this->walk($item, $depth + 1);
            ++$kept;
        }
        if ($omitted > 0 || $existing !== null) {
            $marker = new Truncated('max_elements', $omitted + ($existing === null ? 0 : $existing->omitted));
            if ($isList) {
                $result[] = $marker;
            } else {
                $result['$truncated'] = $marker;
            }
        }

        return $result;
    }

    private function string(string $value): string|Truncated
    {
        if (strlen($value) <= $this->limits->maxStringBytes) {
            return $value;
        }
        $preview = Text::cut($value, $this->limits->maxStringBytes);

        return new Truncated('max_string_bytes', strlen($value) - strlen($preview), $preview);
    }

    /** @param array<mixed> $value */
    private static function countLeaves(array $value): int
    {
        $count = 0;
        foreach ($value as $item) {
            $count += is_array($item) ? max(1, self::countLeaves($item)) : 1;
        }

        return $count;
    }
}
