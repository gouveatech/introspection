<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Model;

/**
 * How one piece of metadata reached the snapshot. Only AVAILABLE carries the value itself; the others are markers
 * that keep the difference between "not exposed", "hidden on purpose", "cut by a limit" and "failed" explicit.
 */
enum Status: string
{
    case AVAILABLE = 'available';
    case UNAVAILABLE = 'unavailable';
    case REDACTED = 'redacted';
    case TRUNCATED = 'truncated';
    case ERROR = 'error';
}
