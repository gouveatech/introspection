<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Model;

/**
 * A note about the collection itself. Codes are stable identifiers; messages are written by this package and never
 * contain exception messages, SQL text, DSNs or collected values.
 */
final class Diagnostic
{
    public function __construct(
        public readonly Severity $severity,
        public readonly string $code,
        public readonly string $message,
    ) {
    }

    public static function info(string $code, string $message): self
    {
        return new self(Severity::INFO, $code, $message);
    }

    public static function warning(string $code, string $message): self
    {
        return new self(Severity::WARNING, $code, $message);
    }

    public static function error(string $code, string $message): self
    {
        return new self(Severity::ERROR, $code, $message);
    }

    /** @return array{severity: string, code: string, message: string} */
    public function toArray(): array
    {
        return ['severity' => $this->severity->value, 'code' => $this->code, 'message' => $this->message];
    }
}
