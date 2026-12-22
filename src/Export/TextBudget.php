<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Export;

use GouveaTech\Introspection\Normalization\Text;

/**
 * Cuts a text document to a byte budget on a line boundary and appends an explicit notice (and, for agent context,
 * the closing delimiter), so a truncated export always says it was truncated and never ends mid-structure.
 *
 * @internal
 */
final class TextBudget
{
    private function __construct()
    {
    }

    public static function fit(string $text, int $maxBytes, string $closing = ''): string
    {
        if (strlen($text) <= $maxBytes) {
            return $text;
        }
        $notice = "\n[output truncated: limit max_output_bytes={$maxBytes}; %d bytes omitted]\n" . $closing;
        $room = max(0, $maxBytes - strlen(sprintf($notice, strlen($text))));
        $cut = Text::cut($text, $room);
        $newline = strrpos($cut, "\n");
        if ($newline !== false) {
            $cut = substr($cut, 0, $newline);
        }

        return $cut . sprintf($notice, strlen($text) - strlen($cut));
    }
}
