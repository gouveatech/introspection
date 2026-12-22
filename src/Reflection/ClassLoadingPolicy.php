<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Reflection;

/**
 * Whether reflection may trigger the registered autoloaders. AUTOLOAD lets a class named by the application (a
 * container target, a route controller, an explicitly listed class) be loaded the same way the application would load
 * it; this package never includes a file by path. LOADED_ONLY inspects classes already declared and reports any
 * other as unavailable, so the set of declared classes does not change.
 */
enum ClassLoadingPolicy: string
{
    case AUTOLOAD = 'autoload';
    case LOADED_ONLY = 'loaded_only';
}
