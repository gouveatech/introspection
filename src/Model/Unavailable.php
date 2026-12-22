<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Model;

/** The public contract of the inspected component does not expose this metadata. Nothing was guessed. */
final class Unavailable implements Marker
{
    public function __construct(public readonly string $reason)
    {
    }

    public function status(): Status
    {
        return Status::UNAVAILABLE;
    }

    public function toArray(): array
    {
        return ['$status' => Status::UNAVAILABLE->value, 'reason' => $this->reason];
    }
}
