<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Examples\SyntheticApp\Service;

enum CustomerStatus: string
{
    case ACTIVE = 'active';
    case BLOCKED = 'blocked';
}
