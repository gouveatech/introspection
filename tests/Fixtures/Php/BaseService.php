<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Fixtures\Php;

#[SpyAttribute(new SpyDefault())]
abstract class BaseService
{
    abstract public function name(): string;

    public static function create(): static
    {
        Spy::$events[] = 'static factory called';

        throw new \LogicException('never');
    }
}
