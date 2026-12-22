<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Console;

use GouveaTech\Console\CommandInterface;
use GouveaTech\Console\ExitCode;
use GouveaTech\Console\InputInterface;
use GouveaTech\Console\OutputChannel;
use GouveaTech\Console\OutputInterface;
use GouveaTech\Introspection\Diff\SnapshotDiffer;
use GouveaTech\Introspection\Exception\CrossTenantSnapshotException;
use GouveaTech\Introspection\Exception\InvalidSnapshotException;
use GouveaTech\Introspection\Serialization\SnapshotReader;

/** @internal registered by IntrospectionCommands */
final class DiffCommand implements CommandInterface
{
    public function __construct(private readonly CommandsConfiguration $configuration)
    {
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $config = $this->configuration;
        if ($config->environment === 'production' && !$config->allowInProduction) {
            $output->writeLine('Introspection is disabled in production. Enable it explicitly in the commands configuration if this is intended.', OutputChannel::STDERR);

            return ExitCode::UNAVAILABLE->value;
        }
        $format = $input->option('format');
        if (!is_string($format) || !OutputFormat::valid($format)) {
            $output->writeLine('--format must be markdown, json or context.', OutputChannel::STDERR);

            return ExitCode::USAGE->value;
        }
        $reader = $config->reader ?? new SnapshotReader($config->introspector->redactionPolicy(), $config->introspector->limits());
        try {
            $before = $reader->fromFile(\GouveaTech\Introspection\Support\Values::string($input->argument('before')));
            $after = $reader->fromFile(\GouveaTech\Introspection\Support\Values::string($input->argument('after')));
            $diff = (new SnapshotDiffer())->diff($before, $after, $input->option('allow-cross-tenant') === true);
        } catch (InvalidSnapshotException | CrossTenantSnapshotException $refused) {
            $output->writeLine($refused->getMessage(), OutputChannel::STDERR);

            return 65;
        }
        $output->writeLine(rtrim(OutputFormat::render($format, $diff, $config->exportLimits), "\n"));

        return ExitCode::SUCCESS->value;
    }
}
