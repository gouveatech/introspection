<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Model;

/**
 * A limit cut this value or collection. For strings, `preview` keeps the leading bytes and `omitted` counts the
 * bytes removed; for collections `omitted` counts the elements removed; for depth it is the omitted subtree.
 */
final class Truncated implements Marker
{
    public function __construct(
        public readonly string $limit,
        public readonly int $omitted,
        public readonly ?string $preview = null,
    ) {
    }

    public function status(): Status
    {
        return Status::TRUNCATED;
    }

    public function toArray(): array
    {
        $data = ['$status' => Status::TRUNCATED->value, 'limit' => $this->limit, 'omitted' => $this->omitted];
        if ($this->preview !== null) {
            $data['preview'] = $this->preview;
        }

        return $data;
    }
}
