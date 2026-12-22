<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Console;

use GouveaTech\Console\CommandInterface;
use GouveaTech\Console\ExitCode;
use GouveaTech\Console\InputInterface;
use GouveaTech\Console\OutputChannel;
use GouveaTech\Console\OutputInterface;
use GouveaTech\Introspection\Exception\InvalidConfigurationException;
use GouveaTech\Introspection\Selection;

/** @internal registered by IntrospectionCommands */
final class InspectCommand implements CommandInterface
{
    /** @param list<string>|null $categories null = every category */
    public function __construct(
        private readonly CommandsConfiguration $configuration,
        private readonly string $name,
        private readonly ?array $categories,
    ) {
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
        $wantsSensitive = $input->hasOption('sensitive') && $input->option('sensitive') === true;
        if ($wantsSensitive && !$config->allowSensitive) {
            $output->writeLine('Sensitive introspection is not enabled in the commands configuration.', OutputChannel::STDERR);

            return ExitCode::UNAVAILABLE->value;
        }
        $requestedSensitive = $this->categories !== null && array_intersect($this->categories, $config->sensitiveCategories) !== [];
        if ($requestedSensitive && !$wantsSensitive) {
            $output->writeLine($this->name . ' reads sensitive metadata: pass --sensitive (and enable it in the configuration).', OutputChannel::STDERR);

            return ExitCode::UNAVAILABLE->value;
        }

        $collectors = $input->option('collector');
        $collectors = is_array($collectors) ? array_values(array_filter($collectors, 'is_string')) : [];
        try {
            $selection = $collectors !== [] ? Selection::collectors(...$collectors) : ($this->categories === null ? Selection::all() : Selection::categories(...$this->categories));
            if ($this->categories !== null && $collectors !== []) {
                $registered = $config->introspector->collectors();
                foreach ($collectors as $id) {
                    if (!in_array($registered[$id] ?? null, $this->categories, true)) {
                        $output->writeLine("The collector '{$id}' is not part of {$this->name}.", OutputChannel::STDERR);

                        return ExitCode::USAGE->value;
                    }
                }
            }
            if (!$wantsSensitive && $config->sensitiveCategories !== []) {
                $selection = $selection->excluding(...$config->sensitiveCategories);
            }
            $snapshot = $config->introspector->snapshot($selection);
        } catch (InvalidConfigurationException $invalid) {
            $output->writeLine($invalid->getMessage(), OutputChannel::STDERR);

            return ExitCode::USAGE->value;
        }
        if (!$wantsSensitive && $this->categories === null && $config->sensitiveCategories !== []) {
            $output->writeLine('Sensitive categories (' . implode(', ', $config->sensitiveCategories) . ') were excluded; pass --sensitive to include them.', OutputChannel::STDERR);
        }
        $output->writeLine(rtrim(OutputFormat::render($format, $snapshot, $config->exportLimits), "\n"));

        return $snapshot->hasFailures() ? ExitCode::FAILURE->value : ExitCode::SUCCESS->value;
    }
}
