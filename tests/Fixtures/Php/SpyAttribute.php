<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Fixtures\Php;

use Attribute;

#[Attribute(Attribute::TARGET_ALL | Attribute::IS_REPEATABLE)]
final class SpyAttribute
{
    public function __construct(public readonly mixed $value = null)
    {
        Spy::$events[] = 'attribute constructed';
    }
}
