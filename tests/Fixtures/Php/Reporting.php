<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Fixtures\Php;

interface Reporting
{
    public function report(string $title): string;
}
