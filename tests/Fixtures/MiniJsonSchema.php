<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Tests\Fixtures;

/**
 * A small JSON Schema (2020-12 subset) validator for the package's own schemas: type, const, enum, required,
 * properties, additionalProperties, propertyNames, items, oneOf, allOf, not, if/then, pattern, minimum and $ref
 * (local and to a sibling file). Enough to prove the exports match the published schemas without a dev dependency.
 */
final class MiniJsonSchema
{
    /** @var array<string, array<mixed>> */
    private array $documents = [];

    public function __construct(private readonly string $directory)
    {
    }

    /** @return list<string> errors, empty when valid */
    public function validate(mixed $value, string $file): array
    {
        $errors = [];
        $this->check($value, $this->document($file), $file, '$', $errors);

        return $errors;
    }

    /** @return array<mixed> */
    private function document(string $file): array
    {
        if (!isset($this->documents[$file])) {
            $decoded = json_decode((string) file_get_contents($this->directory . '/' . $file), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($decoded)) {
                throw new \LogicException("{$file} is not a schema");
            }
            $this->documents[$file] = $decoded;
        }

        return $this->documents[$file];
    }

    /**
     * @param array<mixed> $schema
     * @param list<string> $errors
     */
    private function check(mixed $value, array $schema, string $file, string $path, array &$errors): void
    {
        if (isset($schema['$ref']) && is_string($schema['$ref'])) {
            [$target, $pointer] = array_pad(explode('#', $schema['$ref'], 2), 2, '');
            $targetFile = $target === '' ? $file : $target;
            $node = $this->document($targetFile);
            foreach (array_filter(explode('/', $pointer)) as $part) {
                $node = is_array($node) && isset($node[$part]) ? $node[$part] : throw new \LogicException("Unresolvable {$schema['$ref']}");
            }
            if (!is_array($node)) {
                throw new \LogicException("Unresolvable {$schema['$ref']}");
            }
            $this->check($value, $node, $targetFile, $path, $errors);
        }
        if (array_key_exists('const', $schema) && $value !== $schema['const']) {
            $errors[] = "{$path}: expected " . json_encode($schema['const']);
        }
        if (isset($schema['enum']) && is_array($schema['enum']) && !in_array($value, $schema['enum'], true)) {
            $errors[] = "{$path}: not in enum";
        }
        if (isset($schema['type'])) {
            $types = array_map('strval', array_filter((array) $schema['type'], 'is_string'));
            $actual = match (true) {
                $value === null => 'null',
                is_bool($value) => 'boolean',
                is_int($value) => 'integer',
                is_float($value) => 'number',
                is_string($value) => 'string',
                is_array($value) && array_is_list($value) => 'array', // the exports encode empty maps as [] too
                default => 'object',
            };
            if (!in_array($actual, $types, true) && !($actual === 'integer' && in_array('number', $types, true))) {
                $errors[] = "{$path}: type {$actual} is not " . implode('|', $types);

                return;
            }
        }
        $pattern = $schema['pattern'] ?? null;
        if (is_string($pattern) && is_string($value) && preg_match('/' . str_replace('/', '\/', $pattern) . '/u', $value) !== 1) {
            $errors[] = "{$path}: does not match {$pattern}";
        }
        if (isset($schema['minimum']) && (is_int($value) || is_float($value)) && $value < $schema['minimum']) {
            $errors[] = "{$path}: below minimum";
        }
        if (is_array($value) && !array_is_list($value)) {
            foreach (array_filter((array) ($schema['required'] ?? []), 'is_string') as $required) {
                if (!array_key_exists($required, $value)) {
                    $errors[] = "{$path}: missing {$required}";
                }
            }
            $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
            foreach ($value as $key => $item) {
                $key = (string) $key;
                if (isset($schema['propertyNames']) && is_array($schema['propertyNames'])) {
                    $this->check($key, $schema['propertyNames'], $file, "{$path}.{$key}(name)", $errors);
                }
                if (isset($properties[$key]) && is_array($properties[$key])) {
                    $this->check($item, $properties[$key], $file, "{$path}.{$key}", $errors);
                } elseif (($schema['additionalProperties'] ?? true) === false) {
                    $errors[] = "{$path}: unexpected property {$key}";
                } elseif (is_array($schema['additionalProperties'] ?? null)) {
                    $this->check($item, $schema['additionalProperties'], $file, "{$path}.{$key}", $errors);
                }
            }
        }
        if (is_array($value) && array_is_list($value) && isset($schema['items']) && is_array($schema['items'])) {
            foreach ($value as $index => $item) {
                $this->check($item, $schema['items'], $file, "{$path}[{$index}]", $errors);
            }
        }
        if (isset($schema['oneOf']) && is_array($schema['oneOf'])) {
            $matches = 0;
            foreach ($schema['oneOf'] as $option) {
                $optionErrors = [];
                $this->check($value, (array) $option, $file, $path, $optionErrors);
                $matches += $optionErrors === [] ? 1 : 0;
            }
            if ($matches !== 1) {
                $errors[] = "{$path}: matches {$matches} of the oneOf options";
            }
        }
        foreach ((array) ($schema['allOf'] ?? []) as $part) {
            $this->check($value, (array) $part, $file, $path, $errors);
        }
        if (isset($schema['not']) && is_array($schema['not'])) {
            $notErrors = [];
            $this->check($value, $schema['not'], $file, $path, $notErrors);
            if ($notErrors === []) {
                $errors[] = "{$path}: matches a forbidden schema";
            }
        }
        if (isset($schema['if'], $schema['then']) && is_array($schema['if']) && is_array($schema['then'])) {
            $ifErrors = [];
            $this->check($value, $schema['if'], $file, $path, $ifErrors);
            if ($ifErrors === []) {
                $this->check($value, $schema['then'], $file, $path, $errors);
            }
        }
    }
}
