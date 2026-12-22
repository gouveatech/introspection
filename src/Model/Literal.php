<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Model;

/**
 * A value taken from the application (a column default, an enum backing value, an option default, a constraint
 * expression) rather than a structural name. Collectors wrap such values so the redaction policy can judge them
 * together with the name that owns them; after redaction it is exported as the plain value or as a Redacted marker.
 */
final class Literal
{
    public function __construct(
        public readonly string|int|float|bool|null $value,
        public readonly string $owner,
    ) {
    }
}
