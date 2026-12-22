<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Model;

/**
 * COMPLETE: the collector finished without warnings. PARTIAL: it finished but reported warnings (a schema that does
 * not exist, a class it was not allowed to load); the data is present and the diagnostics say what is missing.
 * FAILED: the collector threw; `data` is null. A failure is never reported as an empty successful result.
 */
enum SectionStatus: string
{
    case COMPLETE = 'complete';
    case PARTIAL = 'partial';
    case FAILED = 'failed';
}
