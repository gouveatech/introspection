<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Integration;

use GouveaTech\DataLayer\Connection;
use GouveaTech\Introspection\Collector\Database\SchemaCollector;
use GouveaTech\Introspection\Exception\UnauthorizedSchemaException;
use GouveaTech\Introspection\Examples\SyntheticApp\Database\SyntheticSchema;
use GouveaTech\Introspection\Export\JsonExporter;
use GouveaTech\Introspection\Introspector;
use GouveaTech\Introspection\Model\Diagnostic;
use GouveaTech\Introspection\Model\Section;
use GouveaTech\Introspection\Model\SectionStatus;
use GouveaTech\Introspection\Tests\Fixtures\Data;
use GouveaTech\Introspection\Tests\Fixtures\SyntheticDatabase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

/** Real SQLite introspection (no mocks): structure, read-only proof, transaction guard and schema authorization. */
#[RequiresPhpExtension('pdo_sqlite')]
final class SqliteSchemaTest extends TestCase
{
    public function testReadsTheStructureOfTheAuthorizedSchema(): void
    {
        $section = self::collect(SyntheticDatabase::memory(), ['main']);
        self::assertSame(SectionStatus::COMPLETE, $section->status);
        $data = Data::arr($section->data);
        self::assertSame('sqlite', $data['driver']);
        self::assertSame(['main'], $data['authorized_schemas']);
        $tables = Data::byId($data, 'schemas', 0, 'tables');
        self::assertSame(['customers', 'invoices'], array_keys($tables), 'Internal sqlite_* tables must be excluded.');

        $columns = Data::byId($tables['customers'], 'columns');
        self::assertSame(['id', 'email', 'status', 'api_token', 'contact_email', 'created_at'], array_keys($columns));
        self::assertSame('VARCHAR(20)', $columns['status']['type']);
        self::assertFalse($columns['status']['nullable']);
        self::assertSame("'active'", $columns['status']['default']);
        self::assertSame(['$status' => 'redacted', 'reason' => 'sensitive_name'], Data::marker($columns['api_token'], 'default'));
        self::assertSame(['$status' => 'redacted', 'reason' => 'personal_name'], Data::marker($columns['contact_email'], 'default'));
        self::assertSame(['name' => null, 'columns' => ['id']], $tables['customers']['primary_key']);

        $foreignKey = Data::arr($tables['invoices'], 'foreign_keys', 0);
        self::assertSame(['customer_id'], $foreignKey['columns']);
        self::assertSame(['schema' => 'main', 'table' => 'customers', 'columns' => ['id']], $foreignKey['references']);
        self::assertSame('cascade', $foreignKey['on_delete']);
        self::assertSame(['customer_id', 'amount_cents'], Data::at($tables['invoices'], 'indexes', 0, 'columns'));
        // Both directions name the same foreign key (schema.owner_table.key) and point at the other table.
        self::assertSame(['id' => 'references:main.invoices.fk_0', 'type' => 'references', 'schema' => 'main', 'table' => 'customers', 'columns' => ['customer_id']], Data::at($tables['invoices'], 'relationships', 0));
        self::assertSame('referenced_by:main.invoices.fk_0', Data::at($tables['customers'], 'relationships', 0, 'id'));

        self::assertSame(['$status' => 'unavailable', 'reason' => 'connection_credentials_are_never_collected'], Data::marker($data, 'credentials'));
        self::assertSame(['$status' => 'unavailable', 'reason' => 'table_rows_are_never_read'], Data::marker($data, 'row_data'));
        self::assertArrayHasKey('check_constraints', Data::arr($data, 'limitations'));
    }

    public function testIntrospectionOfARealFileOpenedReadOnlyNeverWrites(): void
    {
        $path = SyntheticDatabase::file();
        try {
            $hash = hash_file('sha256', $path);
            $mtime = filemtime($path);
            $connection = SyntheticDatabase::readOnly($path);

            $snapshot = (new Introspector([new SchemaCollector($connection, ['main'])]))->snapshot();

            self::assertFalse($snapshot->hasFailures());
            $json = (new JsonExporter())->snapshot($snapshot);
            self::assertStringNotContainsString(SyntheticSchema::CANARY_EMAIL, $json);
            self::assertStringNotContainsString(SyntheticSchema::CANARY_NOTE, $json);
            self::assertStringNotContainsString(basename($path), $json, 'The database file name must not be exported.');

            // The connection really is read-only: a write is refused by SQLite itself.
            try {
                $connection->executeStatement("INSERT INTO customers (email) VALUES ('probe@example.invalid')");
                self::fail('The read-only connection accepted a write.');
            } catch (\Throwable $refused) {
                self::assertStringContainsStringIgnoringCase('readonly', str_replace(['-', ' '], '', $refused->getMessage() . ($refused->getPrevious()?->getMessage() ?? '')));
            }
            unset($connection, $snapshot);
            clearstatcache();
            self::assertSame($hash, hash_file('sha256', $path), 'The database file changed.');
            self::assertSame($mtime, filemtime($path));
        } finally {
            SyntheticDatabase::remove($path);
        }
    }

    public function testRefusesAConnectionInsideATransactionWithoutDisturbingIt(): void
    {
        $connection = SyntheticDatabase::memory();
        $connection->beginTransaction();
        $connection->executeStatement("INSERT INTO customers (email) VALUES ('pending@example.invalid')");

        $section = self::collect($connection, ['main']);

        self::assertSame(SectionStatus::FAILED, $section->status);
        self::assertNull($section->data);
        self::assertSame(['connection_in_transaction', 'collector_failed'], array_map(static fn (Diagnostic $d): string => $d->code, $section->diagnostics));
        self::assertTrue($connection->inTransaction(), 'The application transaction was ended.');
        self::assertCount(2, $connection->select('SELECT id FROM customers'));
        $connection->rollBack();
        self::assertCount(1, $connection->select('SELECT id FROM customers'));
    }

    public function testAMissingSchemaIsAPartialResultNotAnEmptySuccess(): void
    {
        $section = self::collect(SyntheticDatabase::memory(), ['archive', 'main']);
        self::assertSame(SectionStatus::PARTIAL, $section->status);
        self::assertSame('schema_not_found', $section->diagnostics[0]->code);
        $schemas = Data::byId($section->data, 'schemas');
        self::assertFalse($schemas['archive']['found']);
        self::assertSame(['$status' => 'unavailable', 'reason' => 'schema_not_found_or_not_visible'], Data::marker($schemas['archive'], 'tables'));
        self::assertTrue($schemas['main']['found']);
    }

    /** @return iterable<string, array{list<mixed>}> */
    public static function refusedSchemaLists(): iterable
    {
        yield 'empty list' => [[]];
        yield 'injection' => [["main; DROP TABLE customers"]];
        yield 'quoted' => [['"main"']];
        yield 'dotted' => [['main.customers']];
        yield 'non-string' => [[1]];
        yield 'too long' => [[str_repeat('a', 64)]];
        yield 'sqlite temp is fine but empty string is not' => [['']];
    }

    /** @param list<mixed> $schemas */
    #[\PHPUnit\Framework\Attributes\DataProvider('refusedSchemaLists')]
    public function testRefusesSchemaListsThatAreNotExplicitIdentifiers(array $schemas): void
    {
        $this->expectException(UnauthorizedSchemaException::class);
        /** @phpstan-ignore argument.type */
        new SchemaCollector(SyntheticDatabase::memory(), $schemas);
    }

    public function testAMapIsNotAnExplicitList(): void
    {
        $this->expectException(UnauthorizedSchemaException::class);
        /** @phpstan-ignore argument.type */
        new SchemaCollector(SyntheticDatabase::memory(), ['a' => 'main']);
    }

    public function testCollectorsHoldingAConnectionCannotBeSerialized(): void
    {
        $this->expectException(\GouveaTech\Introspection\Exception\IntrospectionException::class);
        serialize(new SchemaCollector(SyntheticDatabase::memory(), ['main']));
    }

    /** @param list<string> $schemas */
    private static function collect(Connection $connection, array $schemas): Section
    {
        $section = (new Introspector([new SchemaCollector($connection, $schemas)]))->snapshot()->section('schema.sqlite');
        self::assertNotNull($section);

        return $section;
    }
}
