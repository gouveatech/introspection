<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Redaction;

use GouveaTech\Introspection\Model\Literal;
use GouveaTech\Introspection\Model\Marker;
use GouveaTech\Introspection\Model\Redacted;
use GouveaTech\Introspection\Model\Truncated;
use GouveaTech\Introspection\Model\Unavailable;
use GouveaTech\Introspection\Normalization\Text;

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
        if ($tree instanceof Unavailable) {
            return new Unavailable(self::redactMarkerReason($tree->reason, $this->policy));
        }
        if ($tree instanceof Redacted) {
            return new Redacted(self::redactMarkerReason($tree->reason, $this->policy));
        }
        if ($tree instanceof Truncated) {
            $limit = Text::clean($tree->limit);
            $preview = $tree->preview === null ? null : Text::clean($tree->preview);
            if ($preview !== null && ($rule = $this->policy->matchLiteral($preview, 'truncated_preview')) !== null) {
                return new Redacted($rule);
            }

            return new Truncated($limit, max(0, $tree->omitted), $preview);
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

    private static function redactMarkerReason(string $reason, RedactionPolicy $policy): string
    {
        $reason = Text::clean($reason);
        $rule = $policy->matchLiteral($reason, 'marker_reason');

        return $rule === null ? $reason : '[redacted:' . $rule . ']';
    }
}
