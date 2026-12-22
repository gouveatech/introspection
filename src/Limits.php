<?php

declare(strict_types=1);

namespace GouveaTech\Introspection;

use GouveaTech\Introspection\Exception\InvalidConfigurationException;

/**
 * Bounds applied while collecting and again while exporting. A value cut by a limit becomes an explicit Truncated
 * marker; nothing is dropped silently.
 *
 * - maxElements: elements kept per list or map (the rest is counted in a trailing Truncated marker).
 * - maxDepth: nesting depth kept (deeper subtrees become a Truncated marker).
 * - maxStringBytes: bytes kept per string, cut on a UTF-8 boundary.
 * - maxOutputBytes: size of one exported document (exporters only).
 */
final class Limits
{
    public function __construct(
        public readonly int $maxElements = 5000,
        public readonly int $maxDepth = 24,
        public readonly int $maxStringBytes = 2048,
        public readonly int $maxOutputBytes = 8 * 1024 * 1024,
    ) {
        if ($maxElements < 1 || $maxElements > 1_000_000) {
            throw new InvalidConfigurationException('maxElements must be between 1 and 1000000.');
        }
        if ($maxDepth < 2 || $maxDepth > 128) {
            throw new InvalidConfigurationException('maxDepth must be between 2 and 128.');
        }
        if ($maxStringBytes < 16 || $maxStringBytes > 1024 * 1024) {
            throw new InvalidConfigurationException('maxStringBytes must be between 16 and 1048576.');
        }
        if ($maxOutputBytes < 1024 || $maxOutputBytes > 256 * 1024 * 1024) {
            throw new InvalidConfigurationException('maxOutputBytes must be between 1024 and 268435456.');
        }
    }
}
