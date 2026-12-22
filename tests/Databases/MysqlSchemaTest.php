<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Databases;

use GouveaTech\Introspection\Examples\SyntheticApp\Database\SyntheticSchema;
use GouveaTech\Introspection\Model\Section;
use GouveaTech\Introspection\Model\SectionStatus;
use GouveaTech\Introspection\Tests\Fixtures\Data;

/** MySQL 8.4: the introspection account holds only REFERENCES on the synthetic database. */
final class MysqlSchemaTest extends DatabaseSchemaTestCase
{
    protected static function driver(): string
    {
        return 'mysql';
    }

    /** @return list<string> */
    protected static function setUpStatements(string $password): array
    {
        $user = "'" . self::RESTRICTED_USER . "'@'%'";

        return [
            'DROP DATABASE IF EXISTS ' . self::SCHEMA,
            'DROP DATABASE IF EXISTS ' . self::OTHER_SCHEMA,
            'CREATE DATABASE ' . self::SCHEMA,
            'CREATE DATABASE ' . self::OTHER_SCHEMA,
            'USE ' . self::SCHEMA,
            ...SyntheticSchema::statements('mysql'),
            ...SyntheticSchema::canaryRows(),
            'CREATE TABLE ' . self::OTHER_SCHEMA . ".hidden_things (id INT PRIMARY KEY, note VARCHAR(60) DEFAULT '" . self::OTHER_CANARY . "')",
            'DROP USER IF EXISTS ' . $user,
            'CREATE USER ' . $user . " IDENTIFIED BY '" . $password . "'",
            'GRANT REFERENCES ON ' . self::SCHEMA . '.* TO ' . $user,
        ];
    }

    protected static function restrictedDsn(string $adminDsn): string
    {
        return (string) preg_replace('/;?dbname=[^;]*/', '', $adminDsn);
    }

    protected static function systemSchemaNames(): array
    {
        return ['information_schema', 'mysql', 'performance_schema', 'sys', 'MySQL'];
    }

    protected static function assertOtherSchemaVisibility(Section $section): void
    {
        // The account has no privilege on the other database, so MySQL hides it entirely.
        self::assertSame(SectionStatus::PARTIAL, $section->status);
        self::assertSame('schema_not_found', $section->diagnostics[0]->code);
        $schemas = array_map(static fn (array $schema): mixed => $schema['found'] ?? null, Data::byId($section->data, 'schemas'));
        self::assertSame([self::SCHEMA => true, self::OTHER_SCHEMA => false], $schemas);
    }
}
