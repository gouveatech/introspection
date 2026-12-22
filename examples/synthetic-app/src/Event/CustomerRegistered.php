<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Examples\SyntheticApp\Event;

final class CustomerRegistered
{
    public function __construct(public readonly int $customerId)
    {
    }
}
