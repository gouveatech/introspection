<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Diff;

/** One structural difference. `before`/`after` hold plain values (markers as {"$status": ...} arrays). */
final class Change
{
    public const ADDED = 'added';
    public const REMOVED = 'removed';
    public const CHANGED = 'changed';

    public function __construct(
        public readonly string $section,
        public readonly string $path,
        public readonly string $type,
        public readonly mixed $before = null,
        public readonly mixed $after = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $data = ['section' => $this->section, 'path' => $this->path, 'type' => $this->type];
        if ($this->type !== self::ADDED) {
            $data['before'] = $this->before;
        }
        if ($this->type !== self::REMOVED) {
            $data['after'] = $this->after;
        }

        return $data;
    }
}
