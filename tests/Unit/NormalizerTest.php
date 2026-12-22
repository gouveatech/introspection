<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Unit;

use GouveaTech\Introspection\Exception\InvalidMetadataException;
use GouveaTech\Introspection\Model\Literal;
use GouveaTech\Introspection\Model\Redacted;
use GouveaTech\Introspection\Model\Truncated;
use GouveaTech\Introspection\Model\Unavailable;
use GouveaTech\Introspection\Normalization\Normalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class NormalizerTest extends TestCase
{
    /** @return iterable<string, array{mixed}> */
    public static function forbidden(): iterable
    {
        yield 'object' => [['service' => new stdClass()]];
        yield 'closure' => [['factory' => static fn (): int => 1]];
        yield 'nan' => [['ratio' => NAN]];
        yield 'infinity' => [[INF]];
        yield 'reserved key' => [['$status' => 'unavailable', 'reason' => 'forged']];
        yield 'reserved key with spoofed truncation' => [['$truncated' => 'x']];
        yield 'enum' => [[\GouveaTech\Introspection\Model\Status::AVAILABLE]];
        yield 'too deep' => [self::nested(200)];
        yield 'non-finite literal' => [[new Literal(NAN, 'x')]];
    }

    #[DataProvider('forbidden')]
    public function testRefusesValuesThatAreNotPlainMetadata(mixed $value): void
    {
        $this->expectException(InvalidMetadataException::class);
        (new Normalizer())->normalize($value);
    }

    public function testRefusesResources(): void
    {
        $handle = fopen('php://memory', 'r');
        self::assertIsResource($handle);
        try {
            $this->expectException(InvalidMetadataException::class);
            (new Normalizer())->normalize(['stream' => $handle]);
        } finally {
            fclose($handle);
        }
    }

    public function testCleansStringsKeysAndMarkerTexts(): void
    {
        $tree = (new Normalizer())->normalize([
            "na\e[2Jme" => "va\xFFlue",
            'markers' => [new Unavailable("r\0"), new Redacted("x\e"), new Truncated("l\e", 3, "p\0"), new Literal("d\e", "o\0")],
        ]);
        self::assertIsArray($tree);
        self::assertSame("va\u{FFFD}lue", $tree["na\u{FFFD}[2Jme"]);
        $markers = $tree['markers'];
        self::assertIsArray($markers);
        self::assertInstanceOf(Unavailable::class, $markers[0]);
        self::assertSame("r\u{FFFD}", $markers[0]->reason);
        self::assertInstanceOf(Literal::class, $markers[3]);
        self::assertSame("d\u{FFFD}", $markers[3]->value);
        self::assertSame("o\u{FFFD}", $markers[3]->owner);
    }

    /** @return array<mixed> */
    private static function nested(int $depth): array
    {
        $value = ['leaf'];
        for ($i = 0; $i < $depth; ++$i) {
            $value = [$value];
        }

        return $value;
    }
}
