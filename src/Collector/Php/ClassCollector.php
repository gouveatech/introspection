<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Collector\Php;

use GouveaTech\Introspection\Collector\CollectionContext;
use GouveaTech\Introspection\Collector\CollectorInterface;
use GouveaTech\Introspection\Exception\InvalidConfigurationException;
use GouveaTech\Introspection\Model\Diagnostic;
use GouveaTech\Introspection\Support\ClassNames;

/**
 * PHP metadata of explicitly listed classes, interfaces, traits and enums: kind, modifiers, parent, interfaces,
 * traits, file (subject to the path policy), declared attribute names, public methods with parameters and return
 * types, and enum cases. See ClassMetadataReader for what reflection never does here. The list is the selection:
 * this collector does not discover classes by scanning directories or including files.
 */
final class ClassCollector implements CollectorInterface
{
    /** @var list<string> */
    private readonly array $classes;

    /** @param iterable<string> $classes fully qualified names */
    public function __construct(iterable $classes, private readonly string $id = 'php')
    {
        $list = [];
        foreach ($classes as $class) {
            if (!is_string($class) || !ClassNames::isValid($class)) {
                throw new InvalidConfigurationException('The class collector accepts fully qualified class-like names only.');
            }
            $list[ltrim($class, '\\')] = true;
        }
        $names = array_keys($list);
        sort($names, SORT_STRING);
        $this->classes = array_map('strval', $names);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function category(): string
    {
        return 'php';
    }

    public function collect(CollectionContext $context): mixed
    {
        $classes = [];
        $missing = 0;
        foreach ($this->classes as $class) {
            $described = $context->describeClass($class);
            if (!is_array($described)) {
                ++$missing;
                $classes[] = ['id' => $class, 'metadata' => $described];
                continue;
            }
            $classes[] = $described;
        }
        if ($missing > 0) {
            $context->report(Diagnostic::warning('classes_unavailable', "{$missing} listed class-like names could not be described."));
        }

        return ['classes' => $classes, 'source_code' => new \GouveaTech\Introspection\Model\Unavailable('source_code_is_never_collected')];
    }
}
