<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Fixtures\Php;

trait Timestamps
{
    public function touch(): void
    {
        Spy::$events[] = 'trait method called';
    }
}
