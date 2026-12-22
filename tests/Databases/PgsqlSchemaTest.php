<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Databases;

use GouveaTech\Introspection\Examples\SyntheticApp\Database\SyntheticSchema;
use GouveaTech\Introspection\Model\Section;
use GouveaTech\Introspection\Model\SectionStatus;
use GouveaTech\Introspection\Tests\Fixtures\Data;

/** PostgreSQL 17: the introspection role has USAGE on the synthetic schema and no privilege on any table. */
final class PgsqlSchemaTest extends DatabaseSchemaTestCase
{
    protected static function driver(): string
    {
        return 'pgsql';
    }

    /** @return list<string> */
    protected static function setUpStatements(string $password): array
    {
        $role = self::RESTRICTED_USER;

        return [
            'DROP SCHEMA IF EXISTS ' . self::SCHEMA . ' CASCADE',
            'DROP SCHEMA IF EXISTS ' . self::OTHER_SCHEMA . ' CASCADE',
            "DO \$\$ BEGIN IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = '{$role}') THEN EXECUTE 'DROP OWNED BY {$role}'; EXECUTE 'DROP ROLE {$role}'; END IF; END \$\$",
            'CREATE SCHEMA ' . self::SCHEMA,
            'CREATE SCHEMA ' . self::OTHER_SCHEMA,
            'SET search_path TO ' . self::SCHEMA,
            ...SyntheticSchema::statements('pgsql'),
            ...SyntheticSchema::canaryRows(),
            'CREATE TABLE ' . self::OTHER_SCHEMA . ".hidden_things (id INT PRIMARY KEY, note TEXT DEFAULT '" . self::OTHER_CANARY . "')",
            'SET search_path TO DEFAULT',
            "CREATE ROLE {$role} LOGIN PASSWORD '{$password}'",
            'GRANT USAGE ON SCHEMA ' . self::SCHEMA . " TO {$role}",
        ];
    }

    protected static function restrictedDsn(string $adminDsn): string
    {
        return $adminDsn;
    }

    protected static function systemSchemaNames(): array
    {
        return ['pg_catalog', 'information_schema', 'pg_toast', 'pg_temp', 'pg_temp_3', 'PG_CATALOG'];
    }

    protected static function assertOtherSchemaVisibility(Section $section): void
    {
        // pg_catalog is readable by every role, so the other schema is visible and, once explicitly authorized, its
        // structure is read (as structural metadata, defaults included). Its rows are still never read.
        self::assertSame(SectionStatus::COMPLETE, $section->status);
        $schemas = array_map(static fn (array $schema): mixed => $schema['found'] ?? null, Data::byId($section->data, 'schemas'));
        self::assertSame([self::SCHEMA => true, self::OTHER_SCHEMA => true], $schemas);
    }
}
