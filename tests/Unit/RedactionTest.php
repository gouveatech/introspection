<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Unit;

use GouveaTech\Introspection\Exception\InvalidConfigurationException;
use GouveaTech\Introspection\Model\Literal;
use GouveaTech\Introspection\Model\Redacted;
use GouveaTech\Introspection\Model\Truncated;
use GouveaTech\Introspection\Model\Unavailable;
use GouveaTech\Introspection\Redaction\LiteralMode;
use GouveaTech\Introspection\Redaction\RedactionPolicy;
use GouveaTech\Introspection\Redaction\Redactor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** All secrets below are synthetic and invalid. */
final class RedactionTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function secrets(): iterable
    {
        yield 'pem private key' => ["-----BEGIN RSA PRIVATE KEY-----\nMIIBsynthetic", 'private_key'];
        yield 'openssh private key' => ['-----BEGIN OPENSSH PRIVATE KEY-----', 'private_key'];
        yield 'jwt' => ['eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiJzeW50aGV0aWMifQ.c3ludGhldGljc2ln', 'jwt'];
        yield 'bearer header' => ['Authorization: Bearer synthetic0123456789abcdef', 'bearer_token'];
        yield 'url with password' => ['mysql://app:synthetic-pass@db.invalid/app', 'url_credentials'];
        yield 'url with empty user' => ['redis://:synthetic-pass@cache.invalid:6379', 'url_credentials'];
        yield 'dsn password' => ['pgsql:host=db.invalid;dbname=app;password=synthetic', 'credential_assignment'];
        yield 'api key assignment' => ['api_key: synthetic-value', 'credential_assignment'];
        yield 'aws key' => ['AKIASYNTHETIC0000000', 'aws_access_key'];
        yield 'github token' => ['ghp_' . str_repeat('a1B2', 9), 'github_token'];
        yield 'slack token' => ['xoxb-0000000000-synthetic', 'slack_token'];
        yield 'stripe-like key' => ['sk_live_' . str_repeat('x', 24), 'api_secret_key'];
        yield 'google api key' => ['AIza' . str_repeat('S', 35), 'google_api_key'];
        yield 'cookie header' => ['Cookie: session=synthetic', 'cookie_header'];
    }

    #[DataProvider('secrets')]
    public function testSecretPatternsAreRedactedWherever(string $secret, string $rule): void
    {
        $redactor = new Redactor(new RedactionPolicy());
        $tree = $redactor->redact(['name' => $secret, 'nested' => [['description' => $secret]], 'literal' => new Literal($secret, 'harmless')]);
        self::assertIsArray($tree);
        foreach ([$tree['name'], self::nested($tree), $tree['literal']] as $value) {
            self::assertInstanceOf(Redacted::class, $value);
            self::assertSame($rule, $value->reason);
        }
        self::assertStringNotContainsString($secret, serialize($tree));
    }

    /** @return iterable<string, array{string|int|float|bool|null, string, string|null}> */
    public static function literals(): iterable
    {
        yield 'password column default' => ['changeme', 'password', 'sensitive_name'];
        yield 'token-like owner' => ['x', 'remember_token', 'sensitive_name'];
        yield 'secret owner with int' => [1234, 'secret_pin', 'sensitive_name'];
        yield 'email owner' => ['x', 'contact_email', 'personal_name'];
        yield 'cpf owner' => ['x', 'cpf', 'personal_name'];
        yield 'email value' => ['someone@example.com', 'note', 'personal_data_email'];
        yield 'cpf value' => ['123.456.789-09', 'code', 'personal_data_cpf'];
        yield 'cnpj value' => ['12.345.678/0001-95', 'code', 'personal_data_cnpj'];
        yield 'phone value' => ['+55 11 91234-5678', 'note', 'personal_data_phone'];
        yield 'high entropy value' => ['Zx9Qw3Er7Ty1Ui5Op2As6Df8Gh4Jk0Lm3Nb', 'note', 'high_entropy'];
        yield 'hex secret' => [str_repeat('ab12', 10), 'note', 'hex_secret'];
        yield 'plain status default' => ['active', 'status', null];
        yield 'number default' => [0, 'amount_cents', null];
        yield 'timestamp default' => ['CURRENT_TIMESTAMP', 'created_at', null];
        yield 'null default' => [null, 'deleted_at', null];
        yield 'boolean default' => [true, 'enabled', null];
    }

    #[DataProvider('literals')]
    public function testLiteralsAreJudgedWithTheirOwner(string|int|float|bool|null $value, string $owner, ?string $rule): void
    {
        $result = (new Redactor(new RedactionPolicy()))->redact(new Literal($value, $owner));
        if ($rule === null) {
            self::assertSame($value, $result);
        } else {
            self::assertInstanceOf(Redacted::class, $result);
            self::assertSame($rule, $result->reason);
        }
    }

    public function testStructuralNamesAreNotTreatedAsLiterals(): void
    {
        // A column named "password" is structure; only its default is a value.
        $tree = (new Redactor(new RedactionPolicy()))->redact(['id' => 'password', 'type' => 'TEXT']);
        self::assertSame(['id' => 'password', 'type' => 'TEXT'], $tree);
    }

    public function testRedactAllModeRemovesEveryLiteral(): void
    {
        $result = (new Redactor(new RedactionPolicy(LiteralMode::REDACT_ALL)))->redact([new Literal('active', 'status'), new Literal(0, 'n')]);
        self::assertIsArray($result);
        self::assertInstanceOf(Redacted::class, $result[0]);
        self::assertInstanceOf(Redacted::class, $result[1]);
    }

    public function testExtraRulesExtendButCannotReplaceBuiltIns(): void
    {
        $policy = new RedactionPolicy(LiteralMode::CHECKED, ['internal_code' => '/^internal_/'], ['ticket' => '/TCK-\d+/']);
        $redactor = new Redactor($policy);
        self::assertInstanceOf(Redacted::class, $redactor->redact(new Literal('x', 'internal_ref')));
        self::assertInstanceOf(Redacted::class, $redactor->redact('see TCK-123'));
        self::assertInstanceOf(Redacted::class, $redactor->redact('-----BEGIN PRIVATE KEY-----'));

        foreach ([['private_key' => '/x/'], ['Bad Name' => '/x/'], ['broken' => '/(/'], ['long' => '/' . str_repeat('a', 1001) . '/']] as $rules) {
            try {
                new RedactionPolicy(LiteralMode::CHECKED, [], $rules);
                self::fail('An invalid or built-in rule was accepted.');
            } catch (InvalidConfigurationException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testSecretsInKeysAndTruncationPreviewsAreRedacted(): void
    {
        $tree = (new Redactor(new RedactionPolicy()))->redact([
            'password=synthetic' => 'value',
            'preview' => new Truncated('max_string_bytes', 10, 'Bearer synthetic0123456789abcdef'),
        ]);
        self::assertIsArray($tree);
        self::assertArrayNotHasKey('password=synthetic', $tree);
        self::assertStringNotContainsString('synthetic0123', serialize($tree));
        self::assertInstanceOf(Redacted::class, $tree['preview']);
    }

    public function testExternalMarkerReasonsAndPreviewsAreRedacted(): void
    {
        $tree = (new Redactor(new RedactionPolicy()))->redact([
            'unavailable' => new Unavailable('token=synthetic-marker-secret'),
            'redacted' => new Redacted('operator@example.invalid'),
            'preview' => new Truncated('max_string_bytes', 4, 'operator@example.invalid'),
        ]);
        self::assertIsArray($tree);
        self::assertInstanceOf(Unavailable::class, $tree['unavailable']);
        self::assertSame('[redacted:credential_assignment]', $tree['unavailable']->reason);
        self::assertInstanceOf(Redacted::class, $tree['redacted']);
        self::assertSame('[redacted:personal_data_email]', $tree['redacted']->reason);
        self::assertInstanceOf(Redacted::class, $tree['preview']);
        self::assertSame('personal_data_email', $tree['preview']->reason);
        self::assertStringNotContainsString('synthetic-marker-secret', serialize($tree));
        self::assertStringNotContainsString('operator@example.invalid', serialize($tree));
    }

    /** @param array<mixed> $tree */
    private static function nested(array $tree): mixed
    {
        $nested = $tree['nested'];
        self::assertIsArray($nested);
        self::assertIsArray($nested[0]);

        return $nested[0]['description'];
    }
}
