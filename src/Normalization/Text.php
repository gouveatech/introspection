<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Normalization;

/**
 * Makes untrusted text safe to store and print: invalid UTF-8 sequences, C0/C1 control characters (ESC included, so
 * no terminal escape sequence survives), DEL, Unicode bidirectional overrides and isolates, zero-width characters and
 * line/paragraph separators become U+FFFD. Line breaks are normalized to "\n"; tabs are kept.
 */
final class Text
{
    private const REPLACEMENT = "\u{FFFD}";

    private function __construct()
    {
    }

    public static function clean(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        if (preg_match('//u', $text) !== 1) {
            $text = self::replaceInvalidUtf8($text);
        }

        // C0 controls except \t and \n, DEL, C1 controls, bidi embeddings/overrides/isolates, zero-width and BOM,
        // line and paragraph separators.
        return (string) preg_replace(
            '/[\x{0000}-\x{0008}\x{000B}-\x{001F}\x{007F}-\x{009F}\x{061C}\x{200B}-\x{200F}\x{2028}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]/u',
            self::REPLACEMENT,
            $text,
        );
    }

    private static function replaceInvalidUtf8(string $text): string
    {
        $valid = '[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}'
            . '|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2}';

        return (string) preg_replace_callback(
            '/(' . $valid . ')|[\x80-\xFF]/s',
            static fn (array $m): string => ($m[1] ?? '') !== '' ? $m[1] : self::REPLACEMENT,
            $text,
        );
    }

    /** Cuts at most $maxBytes bytes without splitting a UTF-8 sequence. */
    public static function cut(string $text, int $maxBytes): string
    {
        if (strlen($text) <= $maxBytes) {
            return $text;
        }
        $cut = substr($text, 0, $maxBytes);
        while ($cut !== '' && preg_match('//u', $cut) !== 1) {
            $cut = substr($cut, 0, -1);
        }

        return $cut;
    }
}
