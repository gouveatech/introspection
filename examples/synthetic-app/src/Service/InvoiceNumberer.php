<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Examples\SyntheticApp\Service;

use GouveaTech\Introspection\Examples\SyntheticApp\Probe;

final class InvoiceNumberer
{
    public function __construct(public readonly string $prefix)
    {
        Probe::hit('construct:InvoiceNumberer');
    }
}
