<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Support;

/** Display names of classes that never leak what PHP appends to anonymous class names (a NUL byte and a path). */
final class ClassNames
{
    private function __construct()
    {
    }

    public static function of(object $object): string
    {
        return self::display($object::class);
    }

    /**
     * Removes the "\0<file>:<line>$<n>" suffix PHP gives anonymous classes, also inside "class::method" targets.
     */
    public static function display(string $class): string
    {
        if (!str_contains($class, "\0")) {
            return $class;
        }
        $class = (string) preg_replace('/\x00.*?\$[0-9a-f]+(?=::|$)/sD', '', $class);
        $nul = strpos($class, "\0");

        return $nul === false ? $class : substr($class, 0, $nul);
    }

    /** A syntactically valid, fully qualified PHP class-like name (leading backslash allowed). */
    public static function isValid(string $name): bool
    {
        return strlen($name) <= 512
            && preg_match('/^\\\\?[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*(?:\\\\[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)*$/D', $name) === 1;
    }
}
