<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Examples\SyntheticApp\View;

use GouveaTech\Mvc\View\ComponentInterface;
use GouveaTech\Mvc\View\RenderContext;
use GouveaTech\Introspection\Examples\SyntheticApp\Probe;

final class BadgeComponent implements ComponentInterface
{
    public function render(RenderContext $context, array $properties, array $slots = []): string
    {
        Probe::hit('component:render');

        return '';
    }
}
