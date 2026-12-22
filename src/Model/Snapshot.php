<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Model;

use GouveaTech\Introspection\Exception\InvalidSnapshotException;
use GouveaTech\Introspection\Support\Tree;
use GouveaTech\Introspection\Version;

/**
 * An immutable, versioned description of an application at one point in time. Every section has already been
 * normalized and passed through the redaction policy: a Snapshot cannot hold an unredacted value.
 *
 * The structural hash covers the schema version, the label and tenant binding, and each section's ID, category,
 * status, data and diagnostics. It excludes `generated_at`, the generator version and the execution scope, so two
 * snapshots of an unchanged application have the same hash.
 */
final class Snapshot
{
    /** @var array<string, Section> */
    private readonly array $sections;

    /**
     * @param list<Section> $sections
     */
    public function __construct(
        public readonly SnapshotContext $context,
        array $sections,
        public readonly string $generatedAt,
        public readonly string $generatorVersion = Version::PACKAGE,
    ) {
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})$/D', $generatedAt) !== 1) {
            throw new InvalidSnapshotException('generated_at must be an ISO-8601 date and time.');
        }
        if (preg_match('/^[0-9A-Za-z.+-]{1,40}$/D', $generatorVersion) !== 1) {
            throw new InvalidSnapshotException('The generator version is invalid.');
        }
        $indexed = [];
        foreach ($sections as $section) {
            if (!$section instanceof Section) {
                throw new InvalidSnapshotException('Snapshots hold Section objects only.');
            }
            if (isset($indexed[$section->id])) {
                throw new InvalidSnapshotException("The section '{$section->id}' appears more than once.");
            }
            $indexed[$section->id] = $section;
        }
        ksort($indexed, SORT_STRING);
        $this->sections = $indexed;
    }

    /** @return array<string, Section> keyed and ordered by section ID */
    public function sections(): array
    {
        return $this->sections;
    }

    public function section(string $id): ?Section
    {
        return $this->sections[$id] ?? null;
    }

    /** @return list<Section> */
    public function category(string $category): array
    {
        return array_values(array_filter($this->sections, static fn (Section $s): bool => $s->category === $category));
    }

    /** True when at least one collector failed. */
    public function hasFailures(): bool
    {
        foreach ($this->sections as $section) {
            if ($section->status === SectionStatus::FAILED) {
                return true;
            }
        }

        return false;
    }

    public function structuralHash(): string
    {
        $sections = [];
        foreach ($this->sections as $section) {
            $sections[] = [
                'id' => $section->id,
                'category' => $section->category,
                'status' => $section->status->value,
                'data' => $section->data,
                'diagnostics' => array_map(static fn (Diagnostic $d): array => [$d->severity->value, $d->code, $d->message], $section->diagnostics),
            ];
        }

        return hash('sha256', Tree::canonicalJson([
            'schema' => Version::SNAPSHOT_SCHEMA,
            'schema_version' => Version::SNAPSHOT_SCHEMA_VERSION,
            'label' => $this->context->label,
            'tenant' => $this->context->tenant,
            'sections' => $sections,
        ]));
    }

    /**
     * The versioned document (schema gouveatech.introspection.snapshot, version 1) as plain PHP arrays.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'schema' => Version::SNAPSHOT_SCHEMA,
            'schema_version' => Version::SNAPSHOT_SCHEMA_VERSION,
            'generator' => ['name' => Version::PACKAGE_NAME, 'version' => $this->generatorVersion],
            'generated_at' => $this->generatedAt,
            'structural_hash' => $this->structuralHash(),
            'context' => $this->context->toArray(),
            'sections' => array_values(array_map(static fn (Section $s): array => $s->toArray(), $this->sections)),
        ];
    }
}
