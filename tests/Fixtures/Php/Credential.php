<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Fixtures\Php;

enum Credential: string
{
    case PUBLIC = 'public';
    case TOKEN = 'tok_synthetic_enum_secret_value_0123456789';
}
