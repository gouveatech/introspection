<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Collector\Database;

use GouveaTech\DataLayer\Connection;
use GouveaTech\Introspection\Model\Unavailable;

/**
 * MySQL 8 through information_schema, one database (schema) at a time, the name always bound. TABLE_ROWS,
 * AUTO_INCREMENT, CARDINALITY and the other statistics columns are not selected. information_schema shows only the
 * objects the connected account holds a privilege on; an account with REFERENCES (or SELECT) on the authorized
 * database sees its whole structure without being able to change it.
 */
final class MySqlSchemaReader extends SchemaReader
{
    private const QUERIES = [
        'schema' => 'SELECT SCHEMA_NAME AS schema_name FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?',
        'tables' => 'SELECT TABLE_NAME AS table_name, TABLE_TYPE AS table_type FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME',
        'columns' => 'SELECT TABLE_NAME AS table_name, COLUMN_NAME AS column_name, ORDINAL_POSITION AS position, COLUMN_TYPE AS column_type, IS_NULLABLE AS is_nullable, COLUMN_DEFAULT AS column_default, EXTRA AS extra FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, ORDINAL_POSITION',
        'indexes' => 'SELECT TABLE_NAME AS table_name, INDEX_NAME AS index_name, NON_UNIQUE AS non_unique, SEQ_IN_INDEX AS position, COLUMN_NAME AS column_name FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX',
        'constraints' => 'SELECT TABLE_NAME AS table_name, CONSTRAINT_NAME AS constraint_name, CONSTRAINT_TYPE AS constraint_type FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, CONSTRAINT_NAME',
        'key_columns' => 'SELECT TABLE_NAME AS table_name, CONSTRAINT_NAME AS constraint_name, COLUMN_NAME AS column_name, ORDINAL_POSITION AS position, REFERENCED_TABLE_SCHEMA AS referenced_schema, REFERENCED_TABLE_NAME AS referenced_table, REFERENCED_COLUMN_NAME AS referenced_column FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION',
        'foreign_key_rules' => 'SELECT TABLE_NAME AS table_name, CONSTRAINT_NAME AS constraint_name, UPDATE_RULE AS update_rule, DELETE_RULE AS delete_rule FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = ? ORDER BY TABLE_NAME, CONSTRAINT_NAME',
        'checks' => "SELECT tc.TABLE_NAME AS table_name, cc.CONSTRAINT_NAME AS constraint_name, cc.CHECK_CLAUSE AS check_clause FROM information_schema.CHECK_CONSTRAINTS cc JOIN information_schema.TABLE_CONSTRAINTS tc ON tc.CONSTRAINT_SCHEMA = cc.CONSTRAINT_SCHEMA AND tc.CONSTRAINT_NAME = cc.CONSTRAINT_NAME AND tc.CONSTRAINT_TYPE = 'CHECK' WHERE cc.CONSTRAINT_SCHEMA = ? ORDER BY tc.TABLE_NAME, cc.CONSTRAINT_NAME",
    ];

    public static function queries(): array
    {
        return self::QUERIES;
    }

    public static function systemSchemas(): array
    {
        return ['information_schema', 'mysql', 'performance_schema', 'sys'];
    }

    public function schemaExists(Connection $connection, string $schema): bool
    {
        return $connection->select(self::QUERIES['schema'], [$schema]) !== [];
    }

    protected function load(Connection $connection, string $schema): void
    {
        foreach ($this->select($connection, 'tables', [$schema]) as $row) {
            $this->addTable(self::text($row['table_name'] ?? null), self::text($row['table_type'] ?? null) === 'VIEW' ? 'view' : 'table');
        }
        foreach ($this->select($connection, 'columns', [$schema]) as $row) {
            $extra = strtolower(self::text($row['extra'] ?? null));
            $this->addColumn(
                self::text($row['table_name'] ?? null),
                self::integer($row['position'] ?? 0),
                self::text($row['column_name'] ?? null),
                self::text($row['column_type'] ?? null),
                self::text($row['is_nullable'] ?? null) === 'YES',
                self::nullableText($row['column_default'] ?? null),
                str_contains($extra, 'auto_increment'),
                str_contains($extra, 'generated') && !str_contains($extra, 'default_generated'),
            );
        }
        foreach ($this->select($connection, 'indexes', [$schema]) as $row) {
            $index = self::text($row['index_name'] ?? null);
            $column = $row['column_name'] ?? null;
            $this->addIndexColumn(
                self::text($row['table_name'] ?? null),
                $index,
                self::integer($row['non_unique'] ?? 1) === 0,
                $index === 'PRIMARY',
                self::integer($row['position'] ?? 0),
                $column === null ? new Unavailable('expression_index_column') : self::text($column),
            );
        }
        $types = [];
        foreach ($this->select($connection, 'constraints', [$schema]) as $row) {
            $table = self::text($row['table_name'] ?? null);
            $name = self::text($row['constraint_name'] ?? null);
            $type = strtolower(str_replace(' ', '_', self::text($row['constraint_type'] ?? null)));
            $types[$table . "\0" . $name] = $type;
            if ($type !== 'check') {
                $this->addConstraint($table, $name, $type);
            }
        }
        foreach ($this->select($connection, 'key_columns', [$schema]) as $row) {
            $table = self::text($row['table_name'] ?? null);
            $name = self::text($row['constraint_name'] ?? null);
            $type = $types[$table . "\0" . $name] ?? '';
            $position = self::integer($row['position'] ?? 0);
            $column = self::text($row['column_name'] ?? null);
            if ($type === 'primary_key') {
                $this->setPrimaryKey($table, $name, $position, $column);
            } elseif ($type === 'foreign_key' && ($row['referenced_table'] ?? null) !== null) {
                $this->addForeignKeyColumn($table, $name, $position, $column, self::nullableText($row['referenced_schema'] ?? null), self::text($row['referenced_table']), self::text($row['referenced_column'] ?? null), null, null);
            }
        }
        foreach ($this->select($connection, 'foreign_key_rules', [$schema]) as $row) {
            $this->setForeignKeyRules(self::text($row['table_name'] ?? null), self::text($row['constraint_name'] ?? null), strtolower(self::text($row['update_rule'] ?? null)), strtolower(self::text($row['delete_rule'] ?? null)));
        }
        foreach ($this->select($connection, 'checks', [$schema]) as $row) {
            $this->addConstraint(self::text($row['table_name'] ?? null), self::text($row['constraint_name'] ?? null), 'check', self::nullableText($row['check_clause'] ?? null));
        }
    }
}
