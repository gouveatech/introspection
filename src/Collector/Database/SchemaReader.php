<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Collector\Database;

use GouveaTech\DataLayer\Connection;
use GouveaTech\Introspection\Model\Literal;
use GouveaTech\Introspection\Model\Unavailable;

/**
 * Base of the dialect readers. Each reader runs only the fixed SELECT statements listed by queries(), against
 * catalog views (sqlite_master and pragma table functions, information_schema, pg_catalog), with the schema and
 * table names bound as parameters. No statement reads a business table, writes, runs DDL or accepts SQL from the
 * caller. Row counts, cardinality statistics and auto-increment counters are deliberately not selected: they
 * describe data, not structure.
 *
 * A reader instance is created for one schema read and discarded.
 *
 * @phpstan-type ForeignKey array{id: string, columns: list<string>, references: array{schema: ?string, table: string, columns: list<string|Unavailable>}, on_update: ?string, on_delete: ?string}
 * @phpstan-type Table array{id: string, type: string, columns: list<array<string, mixed>>, primary_key: array{name: ?string, columns: list<string>}|null, foreign_keys: list<ForeignKey>, indexes: list<array{id: string, unique: bool, primary: bool, columns: list<string|Unavailable>}>, constraints: list<array{id: string, type: string, definition: Literal|null}>}
 */
abstract class SchemaReader
{
    /** @var array<string, string> table => type */
    private array $tables = [];

    /** @var array<string, array<int, array<string, mixed>>> */
    private array $columns = [];

    /** @var array<string, array{name: ?string, columns: array<int, string>}> */
    private array $primaryKeys = [];

    /** @var array<string, array<string, array{unique: bool, primary: bool, columns: array<int, string|Unavailable>}>> */
    private array $indexes = [];

    /** @var array<string, array<string, array{type: string, definition: ?string}>> */
    private array $constraints = [];

    /** @var array<string, array<string, array{columns: array<int, string>, schema: ?string, table: string, referenced: array<int, string|Unavailable>, on_update: ?string, on_delete: ?string}>> */
    private array $foreignKeys = [];

    /** @return array<string, string> query name => fixed SQL */
    abstract public static function queries(): array;

    /**
     * System schemas that may never be authorized for this dialect (compared case-insensitively).
     *
     * @return list<string>
     */
    abstract public static function systemSchemas(): array;

    /** @return array<string, string> metadata this dialect does not expose structurally => reason */
    public static function limitations(): array
    {
        return [];
    }

    abstract public function schemaExists(Connection $connection, string $schema): bool;

    /**
     * Reads one authorized schema and returns its tables sorted by name.
     *
     * @return list<Table>
     */
    public function read(Connection $connection, string $schema): array
    {
        $this->load($connection, $schema);
        ksort($this->tables, SORT_STRING);
        $tables = [];
        foreach ($this->tables as $name => $type) {
            $name = (string) $name;
            $columns = $this->columns[$name] ?? [];
            ksort($columns);
            $primary = $this->primaryKeys[$name] ?? null;
            if ($primary !== null) {
                ksort($primary['columns']);
                $primary = ['name' => $primary['name'], 'columns' => array_values($primary['columns'])];
            }
            $indexes = [];
            $indexMap = $this->indexes[$name] ?? [];
            ksort($indexMap, SORT_STRING);
            foreach ($indexMap as $index => $data) {
                ksort($data['columns']);
                $indexes[] = ['id' => (string) $index, 'unique' => $data['unique'], 'primary' => $data['primary'], 'columns' => array_values($data['columns'])];
            }
            $constraints = [];
            $constraintMap = $this->constraints[$name] ?? [];
            ksort($constraintMap, SORT_STRING);
            foreach ($constraintMap as $constraint => $data) {
                $constraints[] = ['id' => (string) $constraint, 'type' => $data['type'], 'definition' => $data['definition'] === null ? null : new Literal($data['definition'], (string) $constraint)];
            }
            $keys = [];
            $keyMap = $this->foreignKeys[$name] ?? [];
            ksort($keyMap, SORT_STRING);
            foreach ($keyMap as $key => $data) {
                ksort($data['columns']);
                ksort($data['referenced']);
                $keys[] = [
                    'id' => (string) $key,
                    'columns' => array_values($data['columns']),
                    'references' => ['schema' => $data['schema'], 'table' => $data['table'], 'columns' => array_values($data['referenced'])],
                    'on_update' => $data['on_update'],
                    'on_delete' => $data['on_delete'],
                ];
            }
            $tables[] = [
                'id' => $name,
                'type' => $type,
                'columns' => array_values($columns),
                'primary_key' => $primary,
                'foreign_keys' => $keys,
                'indexes' => $indexes,
                'constraints' => $constraints,
            ];
        }

        return $tables;
    }

    abstract protected function load(Connection $connection, string $schema): void;

    /**
     * @param array<int|string, mixed> $parameters
     * @return list<array<string, mixed>>
     */
    protected function select(Connection $connection, string $query, array $parameters): array
    {
        return $connection->select(static::queries()[$query], $parameters);
    }

    protected function addTable(string $name, string $type): void
    {
        $this->tables[$name] ??= $type;
    }

    protected function addColumn(string $table, int $position, string $name, string $type, bool $nullable, ?string $default, bool|Unavailable $autoIncrement, bool $generated): void
    {
        if (!isset($this->tables[$table])) {
            return;
        }
        $this->columns[$table][$position] = [
            'id' => $name,
            'position' => $position,
            'type' => $type,
            'nullable' => $nullable,
            'default' => $default === null ? null : new Literal($default, $name),
            'auto_increment' => $autoIncrement,
            'generated' => $generated,
        ];
    }

    protected function setPrimaryKey(string $table, ?string $name, int $position, string $column): void
    {
        if (!isset($this->tables[$table])) {
            return;
        }
        $this->primaryKeys[$table] ??= ['name' => $name, 'columns' => []];
        $this->primaryKeys[$table]['columns'][$position] = $column;
    }

    protected function addIndexColumn(string $table, string $index, bool $unique, bool $primary, int $position, string|Unavailable $column): void
    {
        if (!isset($this->tables[$table])) {
            return;
        }
        $this->indexes[$table][$index] ??= ['unique' => $unique, 'primary' => $primary, 'columns' => []];
        $this->indexes[$table][$index]['columns'][$position] = $column;
    }

    protected function addConstraint(string $table, string $name, string $type, ?string $definition = null): void
    {
        if (!isset($this->tables[$table])) {
            return;
        }
        $this->constraints[$table][$name] ??= ['type' => $type, 'definition' => $definition];
    }

    protected function addForeignKeyColumn(string $table, string $name, int $position, string $column, ?string $referencedSchema, string $referencedTable, string|Unavailable $referencedColumn, ?string $onUpdate, ?string $onDelete): void
    {
        if (!isset($this->tables[$table])) {
            return;
        }
        $this->foreignKeys[$table][$name] ??= ['columns' => [], 'schema' => $referencedSchema, 'table' => $referencedTable, 'referenced' => [], 'on_update' => $onUpdate, 'on_delete' => $onDelete];
        $this->foreignKeys[$table][$name]['columns'][$position] = $column;
        $this->foreignKeys[$table][$name]['referenced'][$position] = $referencedColumn;
    }

    protected function setForeignKeyRules(string $table, string $name, ?string $onUpdate, ?string $onDelete): void
    {
        if (isset($this->foreignKeys[$table][$name])) {
            $this->foreignKeys[$table][$name]['on_update'] = $onUpdate;
            $this->foreignKeys[$table][$name]['on_delete'] = $onDelete;
        }
    }

    protected static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    protected static function nullableText(mixed $value): ?string
    {
        return $value === null ? null : self::text($value);
    }

    protected static function integer(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    protected static function flag(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 't' || $value === 'true' || $value === 'YES';
    }
}
