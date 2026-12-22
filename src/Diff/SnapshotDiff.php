<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Diff;

use GouveaTech\Introspection\Model\SnapshotContext;
use GouveaTech\Introspection\Version;

/** The structural differences between two snapshots, in a deterministic order. */
final class SnapshotDiff
{
    /** @param list<Change> $changes */
    public function __construct(
        public readonly string $beforeHash,
        public readonly string $afterHash,
        public readonly SnapshotContext $beforeContext,
        public readonly SnapshotContext $afterContext,
        public readonly array $changes,
        public readonly bool $truncated,
    ) {
    }

    public function identical(): bool
    {
        return hash_equals($this->beforeHash, $this->afterHash);
    }

    /** @return list<Change> */
    public function changesIn(string $section): array
    {
        return array_values(array_filter($this->changes, static fn (Change $c): bool => $c->section === $section));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'schema' => Version::DIFF_SCHEMA,
            'schema_version' => Version::DIFF_SCHEMA_VERSION,
            'before' => ['structural_hash' => $this->beforeHash] + $this->beforeContext->toArray(),
            'after' => ['structural_hash' => $this->afterHash] + $this->afterContext->toArray(),
            'identical' => $this->identical(),
            'truncated' => $this->truncated,
            'changes' => array_map(static fn (Change $c): array => $c->toArray(), $this->changes),
        ];
    }
}
