<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Collector\Database;

use GouveaTech\DataLayer\Connection;
use GouveaTech\Introspection\Model\Unavailable;

/**
 * SQLite through sqlite_master and the pragma table-valued functions (SQLite 3.26 or later for table_xinfo). The
 * schema name was checked against pragma_database_list before it is quoted into "schema".sqlite_master; every table
 * name is bound. Check constraints, AUTOINCREMENT and foreign key names are only present in the CREATE statement
 * text, which is not read, so they are reported as unavailable.
 */
final class SqliteSchemaReader extends SchemaReader
{
    private const QUERIES = [
        'schema' => 'SELECT name FROM pragma_database_list WHERE name = ?',
        'tables' => "SELECT name, type FROM %s.sqlite_master WHERE type IN ('table', 'view') AND name NOT LIKE 'sqlite\\_%%' ESCAPE '\\' ORDER BY name",
        'columns' => 'SELECT cid, name, type, "notnull" AS not_null, dflt_value, pk, hidden FROM pragma_table_xinfo(?, ?) ORDER BY cid',
        'foreign_keys' => 'SELECT id, seq, "table" AS referenced_table, "from" AS column_name, "to" AS referenced_column, on_update, on_delete FROM pragma_foreign_key_list(?, ?) ORDER BY id, seq',
        'indexes' => 'SELECT name, "unique" AS is_unique, origin, partial FROM pragma_index_list(?, ?) ORDER BY name',
        'index_columns' => 'SELECT seqno, name FROM pragma_index_info(?, ?) ORDER BY seqno',
    ];

    public static function queries(): array
    {
        return self::QUERIES;
    }

    public static function systemSchemas(): array
    {
        return [];
    }

    public static function limitations(): array
    {
        return [
            'check_constraints' => 'only_in_create_statement_text_which_is_not_read',
            'auto_increment' => 'only_in_create_statement_text_which_is_not_read',
            'foreign_key_names' => 'not_exposed_by_pragma_foreign_key_list',
        ];
    }

    public function schemaExists(Connection $connection, string $schema): bool
    {
        return $connection->select(self::QUERIES['schema'], [$schema]) !== [];
    }

    protected function load(Connection $connection, string $schema): void
    {
        $tables = $connection->select(sprintf(self::QUERIES['tables'], $connection->quoteIdentifier($schema)));
        foreach ($tables as $row) {
            $table = self::text($row['name'] ?? null);
            $this->addTable($table, self::text($row['type'] ?? null) === 'view' ? 'view' : 'table');
            foreach ($this->select($connection, 'columns', [$table, $schema]) as $column) {
                $name = self::text($column['name'] ?? null);
                $hidden = self::integer($column['hidden'] ?? 0);
                if ($hidden === 1) {
                    continue; // hidden columns of virtual tables
                }
                $position = self::integer($column['cid'] ?? 0) + 1;
                $this->addColumn(
                    $table,
                    $position,
                    $name,
                    self::text($column['type'] ?? null),
                    !self::flag($column['not_null'] ?? 0) && self::integer($column['pk'] ?? 0) === 0,
                    self::nullableText($column['dflt_value'] ?? null),
                    new Unavailable('autoincrement_only_in_create_statement'),
                    $hidden === 2 || $hidden === 3,
                );
                $pk = self::integer($column['pk'] ?? 0);
                if ($pk > 0) {
                    $this->setPrimaryKey($table, null, $pk, $name);
                }
            }
            foreach ($this->select($connection, 'foreign_keys', [$table, $schema]) as $key) {
                $referenced = $key['referenced_column'] ?? null;
                $this->addForeignKeyColumn(
                    $table,
                    'fk_' . self::integer($key['id'] ?? 0),
                    self::integer($key['seq'] ?? 0),
                    self::text($key['column_name'] ?? null),
                    $schema,
                    self::text($key['referenced_table'] ?? null),
                    $referenced === null ? new Unavailable('references_the_primary_key_implicitly') : self::text($referenced),
                    strtolower(self::text($key['on_update'] ?? null)),
                    strtolower(self::text($key['on_delete'] ?? null)),
                );
            }
            foreach ($this->select($connection, 'indexes', [$table, $schema]) as $index) {
                $indexName = self::text($index['name'] ?? null);
                $origin = self::text($index['origin'] ?? null);
                $unique = self::flag($index['is_unique'] ?? 0);
                foreach ($this->select($connection, 'index_columns', [$indexName, $schema]) as $indexColumn) {
                    $columnName = $indexColumn['name'] ?? null;
                    $this->addIndexColumn($table, $indexName, $unique, $origin === 'pk', self::integer($indexColumn['seqno'] ?? 0), $columnName === null ? new Unavailable('expression_index_column') : self::text($columnName));
                }
                if ($origin === 'u') {
                    $this->addConstraint($table, $indexName, 'unique');
                }
            }
        }
    }
}
