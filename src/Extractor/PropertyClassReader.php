<?php

declare(strict_types=1);

namespace ApexDocs\Extractor;

use ReflectionClass;
use ReflectionMethod;

/**
 * Which class each class-string property of a controller holds.
 *
 * Base controllers are told what to work with by name:
 *
 *   parent::__construct(storeRequest: StoreUserRequest::class, resource: UserResource::class);
 *
 * The constructor chain is read, never run, so a controller whose constructor
 * opens a connection costs nothing. Property defaults are read the same way.
 *
 * Pure PHP - no framework dependency.
 */
final class PropertyClassReader
{
    private function __construct() {}

    /** @return array<string, string> property name => class name */
    public static function forClass(ReflectionClass $class): array
    {
        $properties = [];
        foreach ($class->getDefaultProperties() as $name => $value) {
            if (is_string($value) && str_contains($value, '\\') && class_exists($value)) {
                $properties[$name] = ltrim($value, '\\');
            }
        }

        $constructor = $class->getConstructor();

        return $constructor === null
            ? $properties
            : array_merge($properties, self::fromConstructor($constructor, []));
    }

    /**
     * @param  array<string, string>  $arguments  parameter name => class name
     * @return array<string, string>
     */
    private static function fromConstructor(ReflectionMethod $constructor, array $arguments): array
    {
        $properties = [];

        foreach ($constructor->getParameters() as $parameter) {
            $name = $parameter->getName();
            if (! isset($arguments[$name]) && $parameter->isDefaultValueAvailable()) {
                $default = $parameter->getDefaultValue();
                if (is_string($default) && str_contains($default, '\\') && class_exists($default)) {
                    $arguments[$name] = ltrim($default, '\\');
                }
            }
            if ($parameter->isPromoted() && isset($arguments[$name])) {
                $properties[$name] = $arguments[$name];
            }
        }

        $body = HandlerBody::of($constructor);
        $tokens = $body->tokens;

        foreach ($tokens as $i => [$id, $text]) {
            if ($body->isConditional($i) || $body->isInClosure($i)) {
                continue;
            }

            if ($text === 'parent' && ($tokens[$i + 2][1] ?? '') === '__construct') {
                $parent = $constructor->getDeclaringClass()->getParentClass();
                $parent = $parent === false ? null : $parent->getConstructor();
                if ($parent !== null) {
                    $passed = self::passed($parent, $body->expressionAt($i), $arguments, $body->names);
                    $properties = array_merge($properties, self::fromConstructor($parent, $passed));
                }
            } elseif ($id === T_VARIABLE && $text === '$this'
                && ($tokens[$i + 1][0] ?? 0) === T_OBJECT_OPERATOR
                && ($tokens[$i + 3][1] ?? '') === '='
            ) {
                $class = self::classIn($body->expressionAt($i + 4), $arguments, $body->names);
                if ($class !== null) {
                    $properties[$tokens[$i + 2][1]] = $class;
                }
            }
        }

        return $properties;
    }

    /**
     * Match the arguments of a `parent::__construct(…)` call, positional or
     * named, to the parameters they fill.
     *
     * @param  list<array{0: int, 1: string}>  $call
     * @param  array<string, string>  $known
     * @return array<string, string>
     */
    private static function passed(ReflectionMethod $constructor, array $call, array $known, NameResolver $names): array
    {
        $parameters = $constructor->getParameters();
        $passed = [];

        foreach (TokenScanner::arguments($call) as $position => $argument) {
            $name = isset($parameters[$position]) ? $parameters[$position]->getName() : null;
            if (($argument[1][1] ?? '') === ':' && $argument[0][0] === T_STRING) {
                $name = $argument[0][1];
                $argument = array_slice($argument, 2);
            }
            $class = self::classIn($argument, $known, $names);
            if ($name !== null && $class !== null) {
                $passed[$name] = $class;
            }
        }

        return $passed;
    }

    /**
     * The one class an expression names, either as `X::class` or through a
     * parameter that holds one. Ambiguity is an answer of "unknown".
     *
     * @param  list<array{0: int, 1: string}>  $tokens
     * @param  array<string, string>  $known
     */
    private static function classIn(array $tokens, array $known, NameResolver $names): ?string
    {
        $found = [];
        foreach ($tokens as $i => [$id, $text]) {
            if ($id === T_VARIABLE && isset($known[substr($text, 1)])) {
                $found[] = $known[substr($text, 1)];
            } elseif (($class = TokenScanner::classConstant($tokens, $i)) !== null) {
                $found[] = $names->resolve($class);
            }
        }
        $found = array_values(array_unique($found));

        return count($found) === 1 ? $found[0] : null;
    }
}
