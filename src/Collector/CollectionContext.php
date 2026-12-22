<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Collector;

use GouveaTech\Introspection\Model\Diagnostic;
use GouveaTech\Introspection\Reflection\ClassMetadataReader;
use GouveaTech\Introspection\Support\PathPolicy;

/**
 * Created for one collector in one run and discarded afterwards: diagnostics and the class description memo never
 * outlive the run, so nothing is cached across snapshots, applications or tenants.
 */
final class CollectionContext
{
    /** @var list<Diagnostic> */
    private array $diagnostics = [];

    /** @var array<string, mixed> */
    private array $classes = [];

    public function __construct(
        public readonly ClassMetadataReader $classReader,
        public readonly PathPolicy $paths,
    ) {
    }

    public function report(Diagnostic $diagnostic): void
    {
        $this->diagnostics[] = $diagnostic;
    }

    /** @return list<Diagnostic> */
    public function diagnostics(): array
    {
        return $this->diagnostics;
    }

    public function reader(): ClassMetadataReader
    {
        return $this->classReader;
    }

    /** Class description memoized for this run only. */
    public function describeClass(string $name): mixed
    {
        return $this->classes[$name] ??= $this->classReader->describe($name);
    }
}
