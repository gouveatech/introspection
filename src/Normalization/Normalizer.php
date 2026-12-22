<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Normalization;

use GouveaTech\Introspection\Exception\InvalidMetadataException;
use GouveaTech\Introspection\Model\Literal;
use GouveaTech\Introspection\Model\Redacted;
use GouveaTech\Introspection\Model\Truncated;
use GouveaTech\Introspection\Model\Unavailable;

/**
 * Turns collector output into the metadata tree: scalars, arrays, markers and (until redaction) Literals. Every
 * string, key and marker text is cleaned (see Text). Objects of any other type are refused, so a collector cannot
 * leak an application object, a closure or a resource into a snapshot by mistake.
 */
final class Normalizer
{
    private const HARD_DEPTH = 128;

    public function normalize(mixed $value): mixed
    {
        return $this->walk($value, 0);
    }

    private function walk(mixed $value, int $depth): mixed
    {
        if ($depth > self::HARD_DEPTH) {
            throw new InvalidMetadataException('Collected metadata is nested more than 128 levels deep.');
        }
        if ($value === null || is_bool($value) || is_int($value)) {
            return $value;
        }
        if (is_float($value)) {
            if (!is_finite($value)) {
                throw new InvalidMetadataException('Collected metadata contains a non-finite number.');
            }

            return $value;
        }
        if (is_string($value)) {
            return Text::clean($value);
        }
        if ($value instanceof Unavailable) {
            return new Unavailable(Text::clean($value->reason));
        }
        if ($value instanceof Redacted) {
            return new Redacted(Text::clean($value->reason));
        }
        if ($value instanceof Truncated) {
            return new Truncated(Text::clean($value->limit), max(0, $value->omitted), $value->preview === null ? null : Text::clean($value->preview));
        }
        if ($value instanceof Literal) {
            $inner = $value->value;
            if (is_float($inner) && !is_finite($inner)) {
                throw new InvalidMetadataException('Collected metadata contains a non-finite number.');
            }

            return new Literal(is_string($inner) ? Text::clean($inner) : $inner, Text::clean($value->owner));
        }
        if (is_array($value)) {
            $result = [];
            foreach ($value as $key => $item) {
                if (is_string($key)) {
                    $key = Text::clean($key);
                    if (str_starts_with($key, '$') && !($key === '$truncated' && $item instanceof Truncated)) {
                        throw new InvalidMetadataException('Metadata keys starting with "$" are reserved for markers.');
                    }
                }
                $result[$key] = $this->walk($item, $depth + 1);
            }

            return $result;
        }

        throw new InvalidMetadataException('Collected metadata may contain only scalars, arrays and markers, not ' . get_debug_type($value) . '.');
    }
}
