<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Redaction;

/**
 * How values taken from the application (column defaults, enum backing values, option defaults, constraint
 * expressions) are treated. CHECKED keeps them unless a rule matches; REDACT_ALL replaces every one of them.
 */
enum LiteralMode: string
{
    case CHECKED = 'checked';
    case REDACT_ALL = 'redact_all';
}
