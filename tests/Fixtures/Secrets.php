<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Fixtures;

use GouveaTech\Introspection\Examples\SyntheticApp\Database\SyntheticSchema;

/** Every synthetic secret, personal datum and canary row planted in the synthetic application. */
final class Secrets
{
    public const ALL = [
        'container parameter' => 'synthetic-secret-parameter',
        'container instance value' => 'synthetic-password-never-collected',
        'module configuration' => 'synthetic-secret-never-collected',
        'sensitive console default' => 'tok_synthetic_should_not_leak',
        'api_token column default' => 'tok_synthetic_default_value',
        'credential in a default' => 'password=synthetic-not-a-secret',
        'e-mail default' => 'contato@example.com',
        'canary row e-mail' => SyntheticSchema::CANARY_EMAIL,
        'canary row note' => SyntheticSchema::CANARY_NOTE,
    ];

    private function __construct()
    {
    }
}
