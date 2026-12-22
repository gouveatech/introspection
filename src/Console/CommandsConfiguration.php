<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Console;

use GouveaTech\Introspection\Exception\InvalidConfigurationException;
use GouveaTech\Introspection\Introspector;
use GouveaTech\Introspection\Limits;
use GouveaTech\Introspection\Serialization\SnapshotReader;

/**
 * What the inspect:* commands may do. The commands refuse to run when $environment is "production" unless
 * $allowInProduction is true, and they never include sensitive categories (by default "schema") unless the
 * configuration enables them with $allowSensitive AND the operator passes --sensitive on that run.
 */
final class CommandsConfiguration
{
    /** @var list<string> */
    public readonly array $sensitiveCategories;

    /** @param list<string> $sensitiveCategories */
    public function __construct(
        public readonly Introspector $introspector,
        public readonly string $environment,
        public readonly bool $allowSensitive = false,
        public readonly bool $allowInProduction = false,
        public readonly Limits $exportLimits = new Limits(),
        public readonly ?SnapshotReader $reader = null,
        array $sensitiveCategories = ['schema'],
    ) {
        if (preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/D', $environment) !== 1) {
            throw new InvalidConfigurationException('The environment name must be a short lowercase identifier such as "development".');
        }
        foreach ($sensitiveCategories as $category) {
            if (!is_string($category) || preg_match('/^[a-z][a-z0-9_-]{0,49}$/D', $category) !== 1) {
                throw new InvalidConfigurationException('Sensitive categories must be category names.');
            }
        }
        $this->sensitiveCategories = array_values(array_unique($sensitiveCategories));
    }
}
