<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Fixtures\Php;

final class SpyDefault
{
    public function __construct()
    {
        Spy::$events[] = 'default evaluated';
    }
}
