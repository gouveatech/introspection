<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Examples\SyntheticApp\Attribute;

use Attribute;
use GouveaTech\Introspection\Examples\SyntheticApp\Probe;

/** Instantiating this attribute is recorded: introspection reads attribute names only. */
#[Attribute(Attribute::TARGET_ALL | Attribute::IS_REPEATABLE)]
final class Audited
{
    public function __construct(public readonly string|object $reason = '')
    {
        Probe::hit('attribute:Audited');
    }
}
