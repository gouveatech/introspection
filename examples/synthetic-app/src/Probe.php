<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Examples\SyntheticApp;

/**
 * Records every time application code of the synthetic application runs. The introspection proofs reset it after
 * the application is wired and assert it is still empty after a snapshot: no constructor, factory, action,
 * middleware, attribute, template, provider, module, component, command or listener ran.
 */
final class Probe
{
    /** @var list<string> */
    private static array $events = [];

    public static function hit(string $what): void
    {
        self::$events[] = $what;
    }

    /** @return list<string> */
    public static function events(): array
    {
        return self::$events;
    }

    public static function reset(): void
    {
        self::$events = [];
    }
}
