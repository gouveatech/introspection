<?php

declare(strict_types=1);

namespace GouveaTech\Introspection;

final class Version
{
    public const PACKAGE_NAME = 'gouveatech/introspection';
    public const PACKAGE = '0.1.0';
    public const SNAPSHOT_SCHEMA = 'gouveatech.introspection.snapshot';
    public const SNAPSHOT_SCHEMA_VERSION = 1;
    public const DIFF_SCHEMA = 'gouveatech.introspection.diff';
    public const DIFF_SCHEMA_VERSION = 1;

    private function __construct()
    {
    }
}
