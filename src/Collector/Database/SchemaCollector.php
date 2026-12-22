<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Collector\Database;

use GouveaTech\DataLayer\Connection;
use GouveaTech\Introspection\Collector\CollectionContext;
use GouveaTech\Introspection\Collector\CollectorInterface;
use GouveaTech\Introspection\Exception\IntrospectionException;
use GouveaTech\Introspection\Exception\InvalidConfigurationException;
use GouveaTech\Introspection\Exception\UnauthorizedSchemaException;
use GouveaTech\Introspection\Model\Diagnostic;
use GouveaTech\Introspection\Model\Unavailable;

/**
 * Structural metadata of explicitly authorized schemas through a gouveatech/datalayer Connection: tables and views,
 * columns (type, nullability, default, auto-increment, generated), primary keys, foreign keys, indexes, unique and
 * check constraints, and the relationships the foreign keys declare (outgoing and incoming among the collected
 * tables).
 *
 * Safety rules:
 * - only the fixed SELECT statements of the dialect reader run; no SQL is accepted from the caller;
 * - only the schemas listed here are read, and system schemas are refused;
 * - a connection with an open transaction is refused: introspection must not run inside the application's
 *   transaction (on PostgreSQL a failing statement would abort it). Use a dedicated connection;
 * - use an account that can read metadata but not change anything (for example REFERENCES only on MySQL and
 *   PostgreSQL): see docs/THREAT-MODEL.md;
 * - column defaults and check expressions are application values and pass through the redaction policy;
 * - connection credentials and the DSN are never read.
 *
 * @phpstan-import-type Table from SchemaReader
 */
final class SchemaCollector implements CollectorInterface
{
    /** @var list<string> */
    private readonly array $schemas;

    private readonly string $driver;

    /**
     * @param list<string> $authorizedSchemas database names (MySQL), schema names (PostgreSQL) or attached database
     *                                        names such as "main" (SQLite)
     */
    public function __construct(
        private readonly Connection $connection,
        array $authorizedSchemas,
        private readonly ?string $id = null,
    ) {
        $driver = $connection->driver();
        if (!in_array($driver, ['sqlite', 'mysql', 'pgsql'], true)) {
            throw new InvalidConfigurationException('Schema introspection supports the sqlite, mysql and pgsql drivers.');
        }
        $this->driver = $driver;
        if ($authorizedSchemas === [] || !array_is_list($authorizedSchemas)) {
            throw new UnauthorizedSchemaException('Schema introspection requires an explicit, non-empty list of authorized schemas.');
        }
        $system = array_map('strtolower', self::readerClass($driver)::systemSchemas());
        $valid = [];
        foreach ($authorizedSchemas as $schema) {
            if (!is_string($schema) || preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,62}$/D', $schema) !== 1) {
                throw new UnauthorizedSchemaException('Authorized schema names must be plain SQL identifiers (letters, digits, underscores).');
            }
            $lower = strtolower($schema);
            if (in_array($lower, $system, true) || ($driver === 'pgsql' && (str_starts_with($lower, 'pg_') || $lower === 'pg_temp'))) {
                throw new UnauthorizedSchemaException("The system schema '{$schema}' cannot be authorized for introspection.");
            }
            $valid[$schema] = $schema;
        }
        ksort($valid, SORT_STRING);
        $this->schemas = array_values($valid);
        if ($id !== null && preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $id) !== 1) {
            throw new InvalidConfigurationException('Collector IDs must be short lowercase identifiers.');
        }
    }

    public function id(): string
    {
        return $this->id ?? 'schema.' . $this->driver;
    }

    public function category(): string
    {
        return 'schema';
    }

    /** @return list<string> */
    public function authorizedSchemas(): array
    {
        return $this->schemas;
    }

    public function collect(CollectionContext $context): mixed
    {
        if ($this->connection->inTransaction()) {
            $context->report(Diagnostic::error('connection_in_transaction', 'The connection has an open transaction; schema introspection was refused so the transaction is not disturbed. Use a dedicated read-only connection.'));

            throw new IntrospectionException('Schema introspection refused: the connection is inside a transaction.');
        }
        $readerClass = self::readerClass($this->driver);
        $schemas = [];
        $tables = [];
        foreach ($this->schemas as $schema) {
            $reader = new $readerClass();
            if (!$reader->schemaExists($this->connection, $schema)) {
                $context->report(Diagnostic::warning('schema_not_found', "The authorized schema '{$schema}' does not exist or is not visible to this account."));
                $schemas[] = ['id' => $schema, 'found' => false, 'tables' => new Unavailable('schema_not_found_or_not_visible')];
                continue;
            }
            $read = $reader->read($this->connection, $schema);
            foreach ($read as $table) {
                $tables[$schema . "\0" . $table['id']] = true;
            }
            $schemas[] = ['id' => $schema, 'found' => true, 'tables' => $read];
        }

        return [
            'driver' => $this->driver,
            'authorized_schemas' => $this->schemas,
            'schemas' => self::withRelationships($schemas),
            'limitations' => array_map(static fn (string $reason): Unavailable => new Unavailable($reason), $readerClass::limitations()),
            'credentials' => new Unavailable('connection_credentials_are_never_collected'),
            'row_data' => new Unavailable('table_rows_are_never_read'),
        ];
    }

    public function __serialize(): array
    {
        throw new IntrospectionException('Schema collectors hold a database connection and cannot be serialized.');
    }

    /** @return class-string<SchemaReader> */
    private static function readerClass(string $driver): string
    {
        return match ($driver) {
            'sqlite' => SqliteSchemaReader::class,
            'mysql' => MySqlSchemaReader::class,
            default => PostgreSqlSchemaReader::class,
        };
    }

    /**
     * Adds to every table the relationships its foreign keys declare and the ones pointing at it from the tables
     * collected here. These are declared relationships, not observed ones.
     *
     * @param list<array{id: string, found: bool, tables: list<Table>|Unavailable}> $schemas
     * @return list<array<string, mixed>>
     */
    private static function withRelationships(array $schemas): array
    {
        $incoming = [];
        foreach ($schemas as $schema) {
            if (!is_array($schema['tables'])) {
                continue;
            }
            foreach ($schema['tables'] as $table) {
                foreach ($table['foreign_keys'] as $key) {
                    $target = ($key['references']['schema'] ?? $schema['id']) . "\0" . $key['references']['table'];
                    $incoming[$target][] = [
                        'id' => 'referenced_by:' . $schema['id'] . '.' . $table['id'] . '.' . $key['id'],
                        'type' => 'referenced_by',
                        'schema' => $schema['id'],
                        'table' => $table['id'],
                        'columns' => $key['columns'],
                    ];
                }
            }
        }
        $result = [];
        foreach ($schemas as $schema) {
            if (!is_array($schema['tables'])) {
                $result[] = $schema;
                continue;
            }
            $tables = [];
            foreach ($schema['tables'] as $table) {
                $relationships = [];
                foreach ($table['foreign_keys'] as $key) {
                    $relationships[] = [
                        'id' => 'references:' . $schema['id'] . '.' . $table['id'] . '.' . $key['id'],
                        'type' => 'references',
                        'schema' => $key['references']['schema'] ?? $schema['id'],
                        'table' => $key['references']['table'],
                        'columns' => $key['columns'],
                    ];
                }
                $relationships = [...$relationships, ...($incoming[$schema['id'] . "\0" . $table['id']] ?? [])];
                usort($relationships, static fn (array $a, array $b): int => strcmp($a['id'], $b['id']));
                $tables[] = $table + ['relationships' => $relationships];
            }
            $result[] = ['id' => $schema['id'], 'found' => $schema['found'], 'tables' => $tables];
        }

        return $result;
    }
}
