<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Redaction;

use GouveaTech\Introspection\Model\Literal;
use GouveaTech\Introspection\Model\Marker;
use GouveaTech\Introspection\Model\Redacted;
use GouveaTech\Introspection\Model\Truncated;

/** Applies a RedactionPolicy to a normalized tree and resolves every Literal. */
final class Redactor
{
    public function __construct(private readonly RedactionPolicy $policy)
    {
    }

    public function redact(mixed $tree): mixed
    {
        if (is_string($tree)) {
            $rule = $this->policy->matchSecret($tree);

            return $rule === null ? $tree : new Redacted($rule);
        }
        if ($tree instanceof Literal) {
            $rule = $this->policy->matchLiteral($tree->value, $tree->owner);

            return $rule === null ? $tree->value : new Redacted($rule);
        }
        if ($tree instanceof Truncated && $tree->preview !== null) {
            $rule = $this->policy->matchSecret($tree->preview);

            return $rule === null ? $tree : new Redacted($rule);
        }
        if ($tree instanceof Marker || !is_array($tree)) {
            return $tree;
        }
        $result = [];
        foreach ($tree as $key => $item) {
            // A key is structural, but a key built from data could still carry a secret: redact the entry.
            if (is_string($key) && $key !== '$truncated' && $this->policy->matchSecret($key) !== null) {
                $result['redacted_key_' . substr(hash('sha256', $key), 0, 12)] = new Redacted('secret_in_key');
                continue;
            }
            $result[$key] = $this->redact($item);
        }

        return $result;
    }
}
