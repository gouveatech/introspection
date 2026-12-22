<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Reflection;

use Closure;
use GouveaTech\Introspection\Model\Unavailable;
use GouveaTech\Introspection\Support\ClassNames;
use ReflectionFunction;
use Throwable;

/**
 * Describes a handler or middleware value without calling it: closures by their declared signature (reflection
 * only), methods and invokable objects by class and method name, other objects by class. Bound variables, the
 * closure body and its source location are never read.
 */
final class CallableDescriber
{
    public function __construct(private readonly ClassMetadataReader $reader)
    {
    }

    /** @return array<string, mixed> */
    public function describe(mixed $value): array
    {
        if ($value instanceof Closure) {
            try {
                return ['type' => 'closure', 'signature' => $this->reader->describeFunction(new ReflectionFunction($value))];
            } catch (Throwable) {
                return ['type' => 'closure', 'signature' => new Unavailable('closure_signature_not_readable')];
            }
        }
        if (is_array($value) && count($value) === 2 && isset($value[0], $value[1]) && is_string($value[1]) && (is_object($value[0]) || is_string($value[0]))) {
            return [
                'type' => 'method',
                'class' => is_object($value[0]) ? ClassNames::of($value[0]) : ClassNames::display($value[0]),
                'method' => $value[1],
                'static' => is_string($value[0]),
            ];
        }
        if (is_string($value)) {
            if (str_contains($value, '::')) {
                [$class, $method] = explode('::', $value, 2);

                return ['type' => 'method', 'class' => ClassNames::display($class), 'method' => $method, 'static' => true];
            }

            return ['type' => 'function', 'function' => $value];
        }
        if (is_object($value)) {
            return ['type' => is_callable($value) ? 'invokable' : 'object', 'class' => ClassNames::of($value)];
        }

        return ['type' => get_debug_type($value)];
    }
}
