<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Model;

enum Severity: string
{
    case INFO = 'info';
    case WARNING = 'warning';
    case ERROR = 'error';
}
