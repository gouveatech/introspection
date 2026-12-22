<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Console;

use GouveaTech\Console\ArgumentDefinition;
use GouveaTech\Console\CommandDefinition;
use GouveaTech\Console\CommandInterface;
use GouveaTech\Console\CommandRegistry;
use GouveaTech\Console\OptionDefinition;
use GouveaTech\Console\ValueType;

/**
 * Registers the introspection commands on a gouveatech/console CommandRegistry:
 *
 *   inspect:container    container entries and service providers
 *   inspect:routes       HTTP and standalone router routes
 *   inspect:schema       database schemas (sensitive: needs allowSensitive and --sensitive)
 *   inspect:application  every registered collector (sensitive categories only with --sensitive)
 *   inspect:diff         compares two snapshot JSON files
 *
 * All take --format=markdown|json|context (default markdown). inspect:* except diff accept --collector=<id>
 * (repeatable) for an explicit selection. Exit codes: 0 success, 1 a collector failed, 64 usage error,
 * 69 refused by configuration (production, sensitive data not enabled), 65 invalid snapshot file.
 * The commands only print to the console output; they never open a network port or write files.
 */
final class IntrospectionCommands
{
    private function __construct()
    {
    }

    public static function register(CommandRegistry $registry, CommandsConfiguration $configuration): void
    {
        $format = new OptionDefinition('format', ValueType::STRING, 'f', false, false, 'markdown', 'Output format: markdown, json or context (for AI agents).');
        $collector = new OptionDefinition('collector', ValueType::STRING, 'c', false, true, null, 'Run only this collector ID (repeatable).');
        $sensitive = new OptionDefinition('sensitive', ValueType::BOOLEAN, null, false, false, false, 'Include sensitive categories such as database schemas (must also be enabled by configuration).');

        foreach ([
            'inspect:container' => ['Show container entries and service providers (metadata only).', ['container', 'providers'], false],
            'inspect:routes' => ['Show declared routes, handlers and middlewares (metadata only).', ['routes'], false],
            'inspect:schema' => ['Show the structure of the authorized database schemas.', ['schema'], true],
            'inspect:application' => ['Show every registered metadata collector.', null, true],
        ] as $name => [$description, $categories, $acceptsSensitive]) {
            $options = $acceptsSensitive ? [$format, $collector, $sensitive] : [$format, $collector];
            $registry->register(
                new CommandDefinition($name, $description, [], $options),
                static fn (): CommandInterface => new InspectCommand($configuration, $name, $categories),
            );
        }
        $registry->register(
            new CommandDefinition('inspect:diff', 'Compare two snapshot JSON files structurally.', [
                new ArgumentDefinition('before', ValueType::STRING, true, null, 'Snapshot JSON file taken first.'),
                new ArgumentDefinition('after', ValueType::STRING, true, null, 'Snapshot JSON file taken later.'),
            ], [
                $format,
                new OptionDefinition('allow-cross-tenant', ValueType::BOOLEAN, null, false, false, false, 'Allow comparing snapshots bound to different tenants.'),
            ]),
            static fn (): CommandInterface => new DiffCommand($configuration),
        );
    }
}
