<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Model;

use GouveaTech\Introspection\Exception\InvalidSnapshotException;
use GouveaTech\Introspection\Support\Tree;

/**
 * The result of one collector. `data` is a normalized, redacted tree (arrays, scalars and the Unavailable, Redacted
 * and Truncated markers); it is null exactly when the section FAILED.
 */
final class Section
{
    /**
     * @param list<Diagnostic> $diagnostics
     */
    public function __construct(
        public readonly string $id,
        public readonly string $category,
        public readonly SectionStatus $status,
        public readonly mixed $data,
        public readonly array $diagnostics = [],
    ) {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $id) !== 1 || preg_match('/^[a-z][a-z0-9_-]{0,49}$/D', $category) !== 1) {
            throw new InvalidSnapshotException('Section IDs and categories must be short lowercase identifiers.');
        }
        if (($status === SectionStatus::FAILED) !== ($data === null)) {
            throw new InvalidSnapshotException('A section has data exactly when it did not fail.');
        }
        if ($data !== null) {
            Tree::assertExportable($data);
        }
    }

    /** @return array{id: string, category: string, status: string, data: mixed, diagnostics: list<array{severity: string, code: string, message: string}>} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'category' => $this->category,
            'status' => $this->status->value,
            'data' => $this->data === null ? null : Tree::toPlain($this->data),
            'diagnostics' => array_map(static fn (Diagnostic $d): array => $d->toArray(), $this->diagnostics),
        ];
    }
}
