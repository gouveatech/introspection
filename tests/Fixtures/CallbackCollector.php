<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Fixtures;

use Closure;
use GouveaTech\Introspection\Collector\CollectionContext;
use GouveaTech\Introspection\Collector\CollectorInterface;

/** A collector whose output is supplied by a test. */
final class CallbackCollector implements CollectorInterface
{
    /** @param Closure(CollectionContext): mixed $callback */
    public function __construct(private readonly string $id, private readonly string $category, private readonly Closure $callback)
    {
    }

    public static function returning(string $id, mixed $data, string $category = 'custom'): self
    {
        return new self($id, $category, static fn (): mixed => $data);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function category(): string
    {
        return $this->category;
    }

    public function collect(CollectionContext $context): mixed
    {
        return ($this->callback)($context);
    }
}
