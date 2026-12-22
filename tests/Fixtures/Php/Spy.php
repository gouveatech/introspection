<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Fixtures\Php;

/** Records application code that runs; reflection tests require it to stay empty. */
final class Spy
{
    /** @var list<string> */
    public static array $events = [];
}
