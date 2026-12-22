<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Model;

/** The redaction policy removed this value. The reason names the rule, never the value. */
final class Redacted implements Marker
{
    public function __construct(public readonly string $reason)
    {
    }

    public function status(): Status
    {
        return Status::REDACTED;
    }

    public function toArray(): array
    {
        return ['$status' => Status::REDACTED->value, 'reason' => $this->reason];
    }
}
