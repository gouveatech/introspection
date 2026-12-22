<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Collector\Database;

use GouveaTech\DataLayer\Connection;
use GouveaTech\Introspection\Model\Unavailable;

/**
 * PostgreSQL through pg_catalog, one schema (namespace) at a time, the name always bound. Only catalog relations and
 * the catalog functions format_type, pg_get_expr and pg_get_constraintdef are used; reltuples and the statistics
 * views are not read. Ordinary tables, partitioned tables, views, materialized views and foreign tables are listed.
 */
final class PostgreSqlSchemaReader extends SchemaReader
{
    private const RELATION_KINDS = "('r', 'p', 'v', 'm', 'f')";

    private const QUERIES = [
        'schema' => 'SELECT nspname AS schema_name FROM pg_catalog.pg_namespace WHERE nspname = ?',
        'tables' => 'SELECT c.relname AS table_name, c.relkind AS kind FROM pg_catalog.pg_class c JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace WHERE n.nspname = ? AND c.relkind IN ' . self::RELATION_KINDS . ' ORDER BY c.relname',
        'columns' => 'SELECT c.relname AS table_name, a.attname AS column_name, a.attnum AS position, pg_catalog.format_type(a.atttypid, a.atttypmod) AS data_type, a.attnotnull AS not_null, pg_catalog.pg_get_expr(d.adbin, d.adrelid) AS column_default, a.attidentity AS identity_kind, a.attgenerated AS generated_kind FROM pg_catalog.pg_attribute a JOIN pg_catalog.pg_class c ON c.oid = a.attrelid JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace LEFT JOIN pg_catalog.pg_attrdef d ON d.adrelid = a.attrelid AND d.adnum = a.attnum WHERE n.nspname = ? AND c.relkind IN ' . self::RELATION_KINDS . ' AND a.attnum > 0 AND NOT a.attisdropped ORDER BY c.relname, a.attnum',
        'indexes' => 'SELECT t.relname AS table_name, i.relname AS index_name, ix.indisunique AS is_unique, ix.indisprimary AS is_primary, k.ord AS position, a.attname AS column_name FROM pg_catalog.pg_index ix JOIN pg_catalog.pg_class t ON t.oid = ix.indrelid JOIN pg_catalog.pg_class i ON i.oid = ix.indexrelid JOIN pg_catalog.pg_namespace n ON n.oid = t.relnamespace CROSS JOIN LATERAL unnest(ix.indkey::pg_catalog.int2[]) WITH ORDINALITY AS k(attnum, ord) LEFT JOIN pg_catalog.pg_attribute a ON a.attrelid = t.oid AND a.attnum = k.attnum AND k.attnum > 0 WHERE n.nspname = ? ORDER BY t.relname, i.relname, k.ord',
        'constraints' => 'SELECT t.relname AS table_name, con.conname AS constraint_name, con.contype AS constraint_type, pg_catalog.pg_get_constraintdef(con.oid) AS definition, k.ord AS position, a.attname AS column_name, fn.nspname AS referenced_schema, ft.relname AS referenced_table, fa.attname AS referenced_column, con.confupdtype AS on_update, con.confdeltype AS on_delete FROM pg_catalog.pg_constraint con JOIN pg_catalog.pg_class t ON t.oid = con.conrelid JOIN pg_catalog.pg_namespace n ON n.oid = t.relnamespace LEFT JOIN LATERAL unnest(con.conkey) WITH ORDINALITY AS k(attnum, ord) ON true LEFT JOIN pg_catalog.pg_attribute a ON a.attrelid = t.oid AND a.attnum = k.attnum LEFT JOIN pg_catalog.pg_class ft ON ft.oid = con.confrelid LEFT JOIN pg_catalog.pg_namespace fn ON fn.oid = ft.relnamespace LEFT JOIN pg_catalog.pg_attribute fa ON fa.attrelid = con.confrelid AND fa.attnum = con.confkey[k.ord] WHERE n.nspname = ? ORDER BY t.relname, con.conname, k.ord',
    ];

    private const ACTIONS = ['a' => 'no action', 'r' => 'restrict', 'c' => 'cascade', 'n' => 'set null', 'd' => 'set default'];
    private const CONSTRAINT_TYPES = ['p' => 'primary_key', 'u' => 'unique', 'f' => 'foreign_key', 'c' => 'check', 'x' => 'exclusion', 'n' => 'not_null', 't' => 'trigger'];

    public static function queries(): array
    {
        return self::QUERIES;
    }

    public static function systemSchemas(): array
    {
        return ['pg_catalog', 'information_schema', 'pg_toast'];
    }

    public function schemaExists(Connection $connection, string $schema): bool
    {
        return $connection->select(self::QUERIES['schema'], [$schema]) !== [];
    }

    protected function load(Connection $connection, string $schema): void
    {
        foreach ($this->select($connection, 'tables', [$schema]) as $row) {
            $kind = self::text($row['kind'] ?? null);
            $this->addTable(self::text($row['table_name'] ?? null), match ($kind) {
                'v' => 'view',
                'm' => 'materialized_view',
                'f' => 'foreign_table',
                'p' => 'partitioned_table',
                default => 'table',
            });
        }
        foreach ($this->select($connection, 'columns', [$schema]) as $row) {
            $default = self::nullableText($row['column_default'] ?? null);
            $identity = self::text($row['identity_kind'] ?? null);
            $this->addColumn(
                self::text($row['table_name'] ?? null),
                self::integer($row['position'] ?? 0),
                self::text($row['column_name'] ?? null),
                self::text($row['data_type'] ?? null),
                !self::flag($row['not_null'] ?? false),
                $default,
                ($identity !== '' && $identity !== "\0") || ($default !== null && str_starts_with($default, 'nextval(')),
                self::text($row['generated_kind'] ?? null) === 's',
            );
        }
        foreach ($this->select($connection, 'indexes', [$schema]) as $row) {
            $column = $row['column_name'] ?? null;
            $this->addIndexColumn(
                self::text($row['table_name'] ?? null),
                self::text($row['index_name'] ?? null),
                self::flag($row['is_unique'] ?? false),
                self::flag($row['is_primary'] ?? false),
                self::integer($row['position'] ?? 0),
                $column === null ? new Unavailable('expression_index_column') : self::text($column),
            );
        }
        foreach ($this->select($connection, 'constraints', [$schema]) as $row) {
            $table = self::text($row['table_name'] ?? null);
            $name = self::text($row['constraint_name'] ?? null);
            $code = self::text($row['constraint_type'] ?? null);
            $type = self::CONSTRAINT_TYPES[$code] ?? 'other';
            $position = self::integer($row['position'] ?? 0);
            $column = $row['column_name'] ?? null;
            $this->addConstraint($table, $name, $type, $type === 'check' || $type === 'exclusion' ? self::nullableText($row['definition'] ?? null) : null);
            if ($column === null) {
                continue;
            }
            if ($type === 'primary_key') {
                $this->setPrimaryKey($table, $name, $position, self::text($column));
            } elseif ($type === 'foreign_key') {
                $referencedColumn = $row['referenced_column'] ?? null;
                $this->addForeignKeyColumn(
                    $table,
                    $name,
                    $position,
                    self::text($column),
                    self::nullableText($row['referenced_schema'] ?? null),
                    self::text($row['referenced_table'] ?? null),
                    $referencedColumn === null ? new Unavailable('referenced_column_not_resolved') : self::text($referencedColumn),
                    self::ACTIONS[self::text($row['on_update'] ?? null)] ?? null,
                    self::ACTIONS[self::text($row['on_delete'] ?? null)] ?? null,
                );
            }
        }
    }
}
