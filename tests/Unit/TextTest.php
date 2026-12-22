<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Unit;

use GouveaTech\Introspection\Normalization\Text;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TextTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function dirty(): iterable
    {
        yield 'invalid utf-8 byte' => ["ab\xFFcd", "ab\u{FFFD}cd"];
        yield 'truncated sequence' => ["x\xE2\x82", "x\u{FFFD}\u{FFFD}"];
        yield 'overlong encoding' => ["\xC0\xAF", "\u{FFFD}\u{FFFD}"];
        yield 'utf-16 surrogate' => ["\xED\xA0\x80", "\u{FFFD}\u{FFFD}\u{FFFD}"];
        yield 'terminal escape sequence' => ["\e[31mred\e[0m", "\u{FFFD}[31mred\u{FFFD}[0m"];
        yield 'osc title injection' => ["\e]0;owned\x07", "\u{FFFD}]0;owned\u{FFFD}"];
        yield 'nul byte' => ["a\0b", "a\u{FFFD}b"];
        yield 'c1 control (CSI)' => ["a\u{009B}b", "a\u{FFFD}b"];
        yield 'next line' => ["a\u{0085}b", "a\u{FFFD}b"];
        yield 'bidi override' => ["admin\u{202E}txt.exe", "admin\u{FFFD}txt.exe"];
        yield 'bidi isolate' => ["a\u{2066}b\u{2069}", "a\u{FFFD}b\u{FFFD}"];
        yield 'zero width' => ["pass\u{200B}word", "pass\u{FFFD}word"];
        yield 'line separator' => ["a\u{2028}b", "a\u{FFFD}b"];
        yield 'bom' => ["\u{FEFF}x", "\u{FFFD}x"];
        yield 'crlf and cr become lf' => ["a\r\nb\rc", "a\nb\nc"];
        yield 'tab and lf kept' => ["a\tb\nc", "a\tb\nc"];
        yield 'plain unicode kept' => ['Configuração ✓', 'Configuração ✓'];
    }

    #[DataProvider('dirty')]
    public function testCleansUntrustedText(string $input, string $expected): void
    {
        self::assertSame($expected, Text::clean($input));
        self::assertSame(1, preg_match('//u', Text::clean($input)));
    }

    public function testCutNeverSplitsAUtf8Sequence(): void
    {
        self::assertSame('ab', Text::cut('abç', 3));
        self::assertSame('abç', Text::cut('abç', 4));
        self::assertSame('', Text::cut('ç', 1));
    }
}
