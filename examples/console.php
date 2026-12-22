<?php

declare(strict_types=1);

/*
 * A console with the inspect:* commands over the synthetic application, the way an application would wire them in
 * its bin/console. Examples:
 *   php examples/console.php inspect:routes
 *   php examples/console.php inspect:container --format=json
 *   php examples/console.php inspect:schema --sensitive --format=context
 *   php examples/console.php inspect:application --format=json > before.json
 *   php examples/console.php inspect:diff before.json after.json
 */

require __DIR__ . '/bootstrap.php';

use GouveaTech\Console\Application;
use GouveaTech\Introspection\Console\CommandsConfiguration;
use GouveaTech\Introspection\Console\IntrospectionCommands;
use GouveaTech\Introspection\Examples\SyntheticApp\SyntheticApplication;

$app = new SyntheticApplication();
// The commands themselves are part of the registry the console collector describes.
IntrospectionCommands::register($app->commands, new CommandsConfiguration(
    introspector: $app->introspector(exampleSqlite()),
    environment: 'development',
    allowSensitive: true,
));

exit((new Application($app->commands, '0.1.0'))->run(exampleArguments()));
