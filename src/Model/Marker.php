<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Model;

/** A value that stands in for metadata that is not plainly present. Exported as {"$status": ..., ...}. */
interface Marker
{
    public function status(): Status;

    /** @return array<string, string|int> */
    public function toArray(): array;
}
