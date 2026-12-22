<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Examples\SyntheticApp\Service;

use GouveaTech\Introspection\Examples\SyntheticApp\Probe;

final class SystemClock
{
    public function __construct()
    {
        Probe::hit('construct:SystemClock');
    }

    public function now(): string
    {
        Probe::hit('call:SystemClock::now');

        return gmdate('Y-m-d\\TH:i:s\\Z');
    }
}
