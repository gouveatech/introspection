<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Collector\Console;

use GouveaTech\Console\ArgumentDefinition;
use GouveaTech\Console\CommandRegistry;
use GouveaTech\Console\OptionDefinition;
use GouveaTech\Introspection\Collector\CollectionContext;
use GouveaTech\Introspection\Collector\CollectorInterface;
use GouveaTech\Introspection\Model\Literal;
use GouveaTech\Introspection\Model\Redacted;

/**
 * Console commands from CommandRegistry::definitions() (gouveatech/console): name, description, service ID,
 * arguments and options with types, flags and defaults. Command factories are never called. Defaults of arguments
 * and options marked sensitive are always redacted; other defaults go through the redaction policy. Descriptions are
 * text written by developers and are exported as untrusted data.
 */
final class ConsoleCommandCollector implements CollectorInterface
{
    public function __construct(private readonly CommandRegistry $registry, private readonly string $id = 'console')
    {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function category(): string
    {
        return 'console';
    }

    public function collect(CollectionContext $context): mixed
    {
        $commands = [];
        foreach ($this->registry->definitions() as $definition) {
            $commands[] = [
                'id' => $definition->name,
                'description' => $definition->description,
                'service' => $definition->serviceId,
                'arguments' => array_map(static fn (ArgumentDefinition $a): array => [
                    'id' => $a->name,
                    'type' => $a->type->value,
                    'required' => $a->required,
                    'sensitive' => $a->sensitive,
                    'default' => self::default($a->default, $a->name, $a->sensitive),
                    'description' => $a->description,
                ], $definition->arguments()),
                'options' => array_map(static fn (OptionDefinition $o): array => [
                    'id' => $o->name,
                    'type' => $o->type->value,
                    'shortcut' => $o->shortcut,
                    'required' => $o->required,
                    'repeatable' => $o->repeatable,
                    'sensitive' => $o->sensitive,
                    'default' => self::default($o->default, $o->name, $o->sensitive),
                    'description' => $o->description,
                ], $definition->options()),
            ];
        }
        usort($commands, static fn (array $a, array $b): int => strcmp($a['id'], $b['id']));

        return ['frozen' => $this->registry->isFrozen(), 'commands' => $commands, 'factories' => new \GouveaTech\Introspection\Model\Unavailable('command_factories_are_never_called')];
    }

    private static function default(mixed $value, string $owner, bool $sensitive): mixed
    {
        if ($value === null) {
            return null;
        }
        if ($sensitive) {
            return new Redacted('sensitive_console_value');
        }
        if (is_array($value)) {
            return array_map(static fn (mixed $item): mixed => is_scalar($item) ? new Literal($item, $owner) : new Redacted('unsupported_default'), array_values($value));
        }

        return is_scalar($value) ? new Literal($value, $owner) : new Redacted('unsupported_default');
    }
}
