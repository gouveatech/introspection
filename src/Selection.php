<?php

declare(strict_types=1);

namespace GouveaTech\Introspection;

use GouveaTech\Introspection\Exception\InvalidConfigurationException;

/** Which collectors a snapshot runs: all of them, some categories, or explicitly named collector IDs. */
final class Selection
{
    /**
     * @param list<string>|null $categories
     * @param list<string>|null $collectors
     * @param list<string> $excludedCategories
     */
    private function __construct(
        public readonly ?array $categories,
        public readonly ?array $collectors,
        public readonly array $excludedCategories = [],
    ) {
    }

    public static function all(): self
    {
        return new self(null, null);
    }

    public static function categories(string ...$categories): self
    {
        return new self(self::names($categories), null);
    }

    public static function collectors(string ...$ids): self
    {
        return new self(null, self::names($ids));
    }

    public function excluding(string ...$categories): self
    {
        return new self($this->categories, $this->collectors, self::names([...$this->excludedCategories, ...$categories]));
    }

    public function includes(string $id, string $category): bool
    {
        if (in_array($category, $this->excludedCategories, true)) {
            return false;
        }
        if ($this->collectors !== null) {
            return in_array($id, $this->collectors, true);
        }

        return $this->categories === null || in_array($category, $this->categories, true);
    }

    /**
     * @param array<string> $names
     * @return list<string>
     */
    private static function names(array $names): array
    {
        if ($names === []) {
            throw new InvalidConfigurationException('A selection needs at least one name.');
        }
        foreach ($names as $name) {
            if (preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $name) !== 1) {
                throw new InvalidConfigurationException('Selection names must be lowercase collector IDs or categories.');
            }
        }
        $names = array_values(array_unique($names));
        sort($names, SORT_STRING);

        return $names;
    }
}
