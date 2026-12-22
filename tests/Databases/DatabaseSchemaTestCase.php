<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Databases;

use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;
use GouveaTech\Introspection\Collector\Database\SchemaCollector;
use GouveaTech\Introspection\Examples\SyntheticApp\Database\SyntheticSchema;
use GouveaTech\Introspection\Export\AgentContextExporter;
use GouveaTech\Introspection\Export\JsonExporter;
use GouveaTech\Introspection\Export\MarkdownExporter;
use GouveaTech\Introspection\Introspector;
use GouveaTech\Introspection\Model\Diagnostic;
use GouveaTech\Introspection\Model\Section;
use GouveaTech\Introspection\Model\SectionStatus;
use GouveaTech\Introspection\Model\Snapshot;
use GouveaTech\Introspection\Tests\Fixtures\Data;
use PHPUnit\Framework\TestCase;

/**
 * Real MySQL / PostgreSQL introspection against disposable servers. An administrator connection (from the
 * environment, CI service containers only) creates the synthetic schema, canary rows, a second schema that is never
 * authorized, and an account that can read the catalog but not one table row. Introspection then runs as that
 * account. Without configuration the tests skip, unless GT_INTROSPECTION_REQUIRE_<DRIVER> is set: then they fail.
 * The fixture refuses any host other than localhost, so the tests can never be pointed at a shared server.
 */
abstract class DatabaseSchemaTestCase extends TestCase
{
    protected const SCHEMA = 'gt_introspection_ci';
    protected const OTHER_SCHEMA = 'gt_introspection_other';
    protected const OTHER_CANARY = 'OTHER-SCHEMA-CANARY-51c0';
    protected const RESTRICTED_USER = 'gt_introspector';

    private static ?Connection $admin = null;
    private static ?Connection $restricted = null;
    private static string $restrictedPassword = '';

    abstract protected static function driver(): string;

    /** Statements that (re)create both schemas, the canaries and the catalog-only account. */
    /** @return list<string> */
    abstract protected static function setUpStatements(string $password): array;

    /** DSN for the restricted account, derived from the admin DSN. */
    abstract protected static function restrictedDsn(string $adminDsn): string;

    public static function tearDownAfterClass(): void
    {
        self::$admin = null;
        self::$restricted = null;
    }

    protected static function admin(): Connection
    {
        if (self::$admin === null) {
            self::boot();
        }

        return self::$admin ?? throw new \LogicException('unreachable');
    }

    protected static function restricted(): Connection
    {
        if (self::$restricted === null) {
            self::boot();
        }

        return self::$restricted ?? throw new \LogicException('unreachable');
    }

    protected static function restrictedPassword(): string
    {
        return self::$restrictedPassword;
    }

    private static function boot(): void
    {
        $prefix = 'GT_INTROSPECTION_' . strtoupper(static::driver()) . '_';
        $dsn = (string) getenv($prefix . 'DSN');
        $required = in_array((string) getenv('GT_INTROSPECTION_REQUIRE_' . strtoupper(static::driver())), ['1', 'true', 'yes'], true);
        if (!extension_loaded('pdo_' . static::driver())) {
            $message = 'pdo_' . static::driver() . ' is not loaded.';
            $required ? self::fail($message . ' GT_INTROSPECTION_REQUIRE_' . strtoupper(static::driver()) . ' is set, so this is a failure.') : self::markTestSkipped($message);
        }
        if ($dsn === '') {
            $message = "{$prefix}DSN is not set: the " . static::driver() . ' integration tests need a disposable server.';
            $required ? self::fail($message . ' GT_INTROSPECTION_REQUIRE_' . strtoupper(static::driver()) . ' is set, so this is a failure.') : self::markTestSkipped($message);
        }
        if (!str_starts_with($dsn, static::driver() . ':') || preg_match('/(?:^|[:;])host=(127\.0\.0\.1|localhost|::1)(?:;|$)/', $dsn) !== 1) {
            self::fail('The database tests only run against a local disposable server (host=127.0.0.1 or localhost).');
        }
        $user = (string) getenv($prefix . 'ADMIN_USER');
        $password = (string) getenv($prefix . 'ADMIN_PASSWORD');
        self::$admin = Connection::connect(new ConnectionConfig($dsn, $user === '' ? null : $user, $password === '' ? null : $password));
        self::$restrictedPassword = 'Synthetic-' . bin2hex(random_bytes(12));
        foreach (static::setUpStatements(self::$restrictedPassword) as $statement) {
            self::$admin->executeStatement($statement);
        }
        self::$restricted = Connection::connect(new ConnectionConfig(static::restrictedDsn($dsn), self::RESTRICTED_USER, self::$restrictedPassword));
    }

    /** @param list<string> $schemas */
    protected static function snapshot(Connection $connection, array $schemas = [self::SCHEMA]): Snapshot
    {
        return (new Introspector([new SchemaCollector($connection, $schemas)]))->snapshot();
    }

    protected static function section(Snapshot $snapshot): Section
    {
        $section = $snapshot->section('schema.' . static::driver());
        self::assertNotNull($section);

        return $section;
    }

    public function testTheRestrictedAccountReadsTheWholeStructure(): void
    {
        $section = self::section(self::snapshot(self::restricted()));
        self::assertSame(SectionStatus::COMPLETE, $section->status, json_encode(array_map(static fn (Diagnostic $d): array => $d->toArray(), $section->diagnostics)) ?: '');
        $data = Data::arr($section->data);
        self::assertSame(static::driver(), $data['driver']);
        self::assertSame([self::SCHEMA], $data['authorized_schemas']);
        $tables = Data::byId($data, 'schemas', 0, 'tables');
        self::assertSame(['customers', 'invoices'], array_keys($tables));

        $columns = Data::byId($tables['customers'], 'columns');
        self::assertSame(['id', 'email', 'status', 'api_token', 'contact_email', 'created_at'], array_keys($columns));
        self::assertFalse($columns['email']['nullable']);
        self::assertTrue($columns['api_token']['nullable']);
        self::assertSame('redacted', Data::marker($columns['api_token'], 'default')['$status']);
        self::assertSame('redacted', Data::marker($columns['contact_email'], 'default')['$status']);
        self::assertTrue($columns['id']['auto_increment'], 'The identity column must be reported.');
        self::assertSame(['id'], Data::at($tables['customers'], 'primary_key', 'columns'));

        $constraints = array_map(static fn (array $constraint): mixed => $constraint['type'] ?? null, Data::byId($tables['customers'], 'constraints'));
        self::assertSame('unique', $constraints['customers_email_unique'] ?? null);
        self::assertSame('check', $constraints['customers_status_check'] ?? null);

        $foreignKey = Data::byId($tables['invoices'], 'foreign_keys')['invoices_customer_fk'] ?? null;
        self::assertIsArray($foreignKey);
        self::assertSame(['customer_id'], $foreignKey['columns']);
        self::assertSame(['schema' => self::SCHEMA, 'table' => 'customers', 'columns' => ['id']], $foreignKey['references']);
        self::assertSame('cascade', $foreignKey['on_delete']);
        $indexes = array_map(static fn (array $index): mixed => $index['columns'] ?? null, Data::byId($tables['invoices'], 'indexes'));
        self::assertSame(['customer_id', 'amount_cents'], $indexes['invoices_customer_index'] ?? null);
        self::assertContains('referenced_by:' . self::SCHEMA . '.invoices.invoices_customer_fk', Data::column($tables['customers'], 'id', 'relationships'));
    }

    public function testNoRowCredentialOrUnauthorizedSchemaReachesAnyExport(): void
    {
        foreach ([self::restricted(), self::admin()] as $connection) {
            $snapshot = self::snapshot($connection);
            foreach ([(new JsonExporter())->snapshot($snapshot), (new MarkdownExporter())->snapshot($snapshot), (new AgentContextExporter())->snapshot($snapshot)] as $output) {
                foreach ([SyntheticSchema::CANARY_EMAIL, SyntheticSchema::CANARY_NOTE, self::OTHER_CANARY, self::OTHER_SCHEMA, 'hidden_things', self::restrictedPassword(), 'tok_synthetic_default_value', 'password=synthetic-not-a-secret', 'contato@example.com'] as $forbidden) {
                    self::assertStringNotContainsString($forbidden, $output);
                }
                $adminPassword = (string) getenv('GT_INTROSPECTION_' . strtoupper(static::driver()) . '_ADMIN_PASSWORD');
                if (strlen($adminPassword) >= 4) {
                    self::assertStringNotContainsString($adminPassword, $output);
                }
            }
        }
    }

    public function testTheRestrictedAccountCanNeitherReadNorWriteRows(): void
    {
        foreach (['SELECT email FROM ' . self::SCHEMA . '.customers', "INSERT INTO " . self::SCHEMA . ".customers (email) VALUES ('probe@example.invalid')", 'DELETE FROM ' . self::SCHEMA . '.invoices'] as $statement) {
            try {
                str_starts_with($statement, 'SELECT') ? self::restricted()->select($statement) : self::restricted()->executeStatement($statement);
                self::fail('The catalog-only account was allowed to run: ' . $statement);
            } catch (\Throwable $denied) {
                self::assertStringNotContainsString('catalog-only account was allowed', $denied->getMessage());
            }
        }
        self::assertSame(1, count(self::admin()->select('SELECT id FROM ' . self::SCHEMA . '.customers')), 'The canary row must still be there, unchanged.');
    }

    public function testASchemaTheAccountCannotSeeIsPartialAndSystemSchemasAreRefused(): void
    {
        $section = self::section(self::snapshot(self::restricted(), [self::SCHEMA, self::OTHER_SCHEMA]));
        static::assertOtherSchemaVisibility($section);
        foreach (static::systemSchemaNames() as $system) {
            try {
                new SchemaCollector(self::restricted(), [$system]);
                self::fail("The system schema {$system} was accepted.");
            } catch (\GouveaTech\Introspection\Exception\UnauthorizedSchemaException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testRefusesAConnectionInsideATransactionWithoutDisturbingIt(): void
    {
        $admin = self::admin();
        $admin->beginTransaction();
        try {
            $admin->executeStatement('UPDATE ' . self::SCHEMA . ".customers SET status = 'blocked'");
            $section = self::section(self::snapshot($admin));
            self::assertSame(SectionStatus::FAILED, $section->status);
            self::assertSame('connection_in_transaction', $section->diagnostics[0]->code);
            self::assertTrue($admin->inTransaction());
            // The transaction is still usable (PostgreSQL would have aborted it after a failed statement).
            self::assertSame('blocked', $admin->select('SELECT status FROM ' . self::SCHEMA . '.customers')[0]['status'] ?? null);
        } finally {
            $admin->rollBack();
        }
        self::assertSame('active', $admin->select('SELECT status FROM ' . self::SCHEMA . '.customers')[0]['status'] ?? null);
    }

    public function testTheStructuralHashIsStableAcrossRunsAndAccounts(): void
    {
        $first = self::snapshot(self::restricted())->structuralHash();
        self::assertSame($first, self::snapshot(self::restricted())->structuralHash());
        self::assertSame($first, self::snapshot(self::admin())->structuralHash(), 'Both accounts must see the same structure of the authorized schema.');
    }

    /** @return list<string> */
    abstract protected static function systemSchemaNames(): array;

    abstract protected static function assertOtherSchemaVisibility(Section $section): void;
}
