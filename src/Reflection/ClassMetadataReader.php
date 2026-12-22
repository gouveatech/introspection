<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Reflection;

use GouveaTech\Introspection\Model\Literal;
use GouveaTech\Introspection\Model\Unavailable;
use GouveaTech\Introspection\Support\ClassNames;
use GouveaTech\Introspection\Support\PathPolicy;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionEnum;
use ReflectionEnumBackedCase;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionType;
use Throwable;

/**
 * Describes PHP classes, interfaces, traits and enums through reflection, without running application code:
 *
 * - no constructor, method, factory or attribute is called or instantiated (ReflectionAttribute::newInstance() and
 *   getArguments() are never used: arguments may hold `new` expressions since PHP 8.1);
 * - parameter defaults are not evaluated (ReflectionParameter::getDefaultValue() may instantiate objects): only
 *   their presence is reported;
 * - doc comments and source code are never read;
 * - classes are found through the autoloaders only when the ClassLoadingPolicy allows it, never by file path.
 *
 * Enum backing values are reported as Literals (they are compile-time constants) and go through redaction.
 */
final class ClassMetadataReader
{
    public function __construct(
        private readonly ClassLoadingPolicy $loading = ClassLoadingPolicy::AUTOLOAD,
        private readonly PathPolicy $paths = new PathPolicy(),
    ) {
    }

    public function loadingPolicy(): ClassLoadingPolicy
    {
        return $this->loading;
    }

    /**
     * Whether the class-like name is declared, loading it through the autoloaders when the policy allows.
     * An autoloader that throws counts as "not found"; the exception is not propagated.
     */
    public function exists(string $name): bool
    {
        if (!ClassNames::isValid($name)) {
            return false;
        }
        $autoload = $this->loading === ClassLoadingPolicy::AUTOLOAD;
        try {
            return class_exists($name, $autoload) || interface_exists($name, $autoload) || trait_exists($name, $autoload) || enum_exists($name, $autoload);
        } catch (Throwable) {
            return false;
        }
    }

    /** @return array<string, mixed>|Unavailable */
    public function describe(string $name): array|Unavailable
    {
        if (!ClassNames::isValid($name)) {
            return new Unavailable('invalid_class_name');
        }
        if (!$this->exists($name)) {
            return new Unavailable($this->loading === ClassLoadingPolicy::AUTOLOAD ? 'class_not_found' : 'class_not_loaded_and_autoload_disabled');
        }
        /** @var class-string $name */
        $class = new ReflectionClass($name);

        $data = [
            'id' => ClassNames::display($class->getName()),
            'kind' => $class->isEnum() ? 'enum' : ($class->isInterface() ? 'interface' : ($class->isTrait() ? 'trait' : 'class')),
            'abstract' => $class->isAbstract() && !$class->isInterface() && !$class->isTrait(),
            'final' => $class->isFinal(),
            'readonly' => method_exists($class, 'isReadOnly') && $class->isReadOnly(),
            'anonymous' => $class->isAnonymous(),
            'internal' => $class->isInternal(),
            'parent' => ($parent = $class->getParentClass()) === false ? null : ClassNames::display($parent->getName()),
            'interfaces' => self::sortedNames($class->getInterfaceNames()),
            'traits' => self::sortedNames($class->getTraitNames()),
            'file' => $this->file($class),
            'attributes' => self::attributes($class->getAttributes()),
            'methods' => $this->methods($class),
        ];
        if ($class->isEnum()) {
            $data['enum'] = $this->enumCases($name);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function describeFunction(ReflectionFunctionAbstract $function): array
    {
        return [
            'parameters' => array_map(self::parameter(...), $function->getParameters()),
            'return_type' => self::type($function->getReturnType()),
            'attributes' => self::attributes($function->getAttributes()),
        ];
    }

    /**
     * Public constructor parameters of an instantiable class: the dependencies an autowiring container would need.
     *
     * @return list<array<string, mixed>>|Unavailable
     */
    public function constructorParameters(string $name): array|Unavailable
    {
        if (!$this->exists($name)) {
            return new Unavailable($this->loading === ClassLoadingPolicy::AUTOLOAD ? 'class_not_found' : 'class_not_loaded_and_autoload_disabled');
        }
        /** @var class-string $name */
        $constructor = (new ReflectionClass($name))->getConstructor();

        return $constructor === null ? [] : array_map(self::parameter(...), $constructor->getParameters());
    }

    /** @return list<array<string, mixed>>|Unavailable public methods declared or inherited, sorted by name */
    public function publicMethods(string $name): array|Unavailable
    {
        if (!$this->exists($name)) {
            return new Unavailable($this->loading === ClassLoadingPolicy::AUTOLOAD ? 'class_not_found' : 'class_not_loaded_and_autoload_disabled');
        }
        /** @var class-string $name */
        return $this->methods(new ReflectionClass($name));
    }

    /**
     * @param ReflectionClass<object> $class
     * @return list<array<string, mixed>>
     */
    private function methods(ReflectionClass $class): array
    {
        $methods = [];
        foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $methods[$method->getName()] = [
                'id' => $method->getName(),
                'declaring_class' => ClassNames::display($method->getDeclaringClass()->getName()),
                'static' => $method->isStatic(),
                'abstract' => $method->isAbstract(),
                'final' => $method->isFinal(),
                'constructor' => $method->isConstructor(),
            ] + $this->describeFunction($method);
        }
        ksort($methods, SORT_STRING);

        return array_values($methods);
    }

    /** @return list<array{id: string, value: Literal|null}>|Unavailable */
    private function enumCases(string $name): array|Unavailable
    {
        try {
            /** @var class-string<\UnitEnum> $name */
            $enum = new ReflectionEnum($name);
            $cases = [];
            foreach ($enum->getCases() as $case) {
                $cases[] = [
                    'id' => $case->getName(),
                    'value' => $case instanceof ReflectionEnumBackedCase ? new Literal($case->getBackingValue(), $case->getName()) : null,
                ];
            }

            return $cases;
        } catch (Throwable) {
            return new Unavailable('enum_cases_not_readable');
        }
    }

    /** @param ReflectionClass<object> $class */
    private function file(ReflectionClass $class): mixed
    {
        $file = $class->getFileName();

        return $file === false ? null : $this->paths->display($file);
    }

    /** @return array<string, mixed> */
    private static function parameter(ReflectionParameter $parameter): array
    {
        $hasDefault = $parameter->isDefaultValueAvailable();

        return [
            'id' => $parameter->getName(),
            'position' => $parameter->getPosition(),
            'type' => self::type($parameter->getType()),
            'optional' => $parameter->isOptional(),
            'nullable' => $parameter->allowsNull(),
            'variadic' => $parameter->isVariadic(),
            'by_reference' => $parameter->isPassedByReference(),
            'promoted' => $parameter->isPromoted(),
            'has_default' => $hasDefault,
            'default' => $hasDefault ? new Unavailable('default_not_evaluated') : null,
            'attributes' => self::attributes($parameter->getAttributes()),
        ];
    }

    private static function type(?ReflectionType $type): ?string
    {
        return $type === null ? null : ClassNames::display((string) $type);
    }

    /**
     * Names and targets only. Arguments are not evaluated and the attribute is never instantiated.
     *
     * @param list<ReflectionAttribute<object>> $attributes
     * @return list<array<string, mixed>>
     */
    private static function attributes(array $attributes): array
    {
        $result = [];
        foreach ($attributes as $attribute) {
            $result[] = [
                'id' => ClassNames::display($attribute->getName()),
                'repeated' => $attribute->isRepeated(),
                'arguments' => new Unavailable('attribute_arguments_not_evaluated'),
            ];
        }
        usort($result, static fn (array $a, array $b): int => strcmp((string) $a['id'], (string) $b['id']));

        return $result;
    }

    /**
     * @param array<string> $names
     * @return list<string>
     */
    private static function sortedNames(array $names): array
    {
        $names = array_map(ClassNames::display(...), array_values($names));
        sort($names, SORT_STRING);

        return $names;
    }
}
