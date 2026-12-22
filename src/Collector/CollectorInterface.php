<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Collector;

/**
 * A source of metadata. Implementations must be read-only: they may call only metadata accessors of the inspected
 * component (never factories, handlers, controllers, middlewares, providers' register/boot, or writes), must emit
 * only explicitly selected fields (scalars, arrays, markers and Literals for application values), and must report
 * metadata their source does not expose as Unavailable instead of guessing. Collectors keep no state between runs.
 */
interface CollectorInterface
{
    /** Unique, stable section ID such as "container" or "schema.sqlite.main". */
    public function id(): string;

    /** Category used for selection: container, providers, routes, mvc, schema, php, console, events. */
    public function category(): string;

    /** Returns the raw metadata tree; diagnostics go to the context. Throwing marks the section FAILED. */
    public function collect(CollectionContext $context): mixed;
}
