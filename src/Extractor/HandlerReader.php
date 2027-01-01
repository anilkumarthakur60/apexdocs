<?php

declare(strict_types=1);

namespace ApexDocs\Extractor;

use ReflectionClass;
use ReflectionMethod;

/**
 * Follows a route handler through the source: its own body, then the methods of
 * the same controller it calls. A base controller usually keeps the interesting
 * part, such as which FormRequest validates a write, one or two calls away.
 *
 * Nothing is executed and no controller is constructed.
 *
 * Pure PHP - no framework dependency.
 */
final class HandlerReader
{
    /** Calls followed from the handler. Deeper helpers say little about the endpoint. */
    private const MAX_DEPTH = 3;

    private function __construct() {}

    /**
     * The handler's body first, then the bodies it reaches, nearest first.
     *
     * @return list<HandlerBody>
     */
    public static function bodies(ReflectionClass $controller, ReflectionMethod $handler): array
    {
        $bodies = [];
        $seen = [];
        $queue = [[$handler, 0, false]];

        while ($queue !== []) {
            [$method, $depth, $optional] = array_shift($queue);
            $key = strtolower($method->class.'::'.$method->name);
            if (isset($seen[$key]) || $method->getFileName() === false) {
                continue;
            }
            $seen[$key] = true;
            $bodies[] = $body = HandlerBody::of($method, $optional);

            if ($depth >= self::MAX_DEPTH) {
                continue;
            }
            foreach (array_keys($body->tokens) as $i) {
                $called = self::calledAt($controller, $body, $i);
                if ($called !== null) {
                    $queue[] = [$called, $depth + 1, $body->isConditional($i)];
                }
            }
        }

        return $bodies;
    }

    /**
     * The controller method called by the tokens at $index: `$this->name(`,
     * `self::name(`, `static::name(` or `parent::name(`.
     */
    public static function calledAt(ReflectionClass $controller, HandlerBody $body, int $index): ?ReflectionMethod
    {
        $tokens = $body->tokens;
        $operator = $tokens[$index + 1][0] ?? 0;
        $name = $tokens[$index + 2] ?? [0, ''];

        if ($name[0] !== T_STRING || ($tokens[$index + 3][1] ?? '') !== '(') {
            return null;
        }

        $target = strtolower($tokens[$index][1]);
        $class = match (true) {
            $target === '$this' && $operator === T_OBJECT_OPERATOR,
            $target === 'static' && $operator === T_DOUBLE_COLON => $controller,
            $target === 'self' && $operator === T_DOUBLE_COLON => $body->method->getDeclaringClass(),
            $target === 'parent' && $operator === T_DOUBLE_COLON => $body->method->getDeclaringClass()->getParentClass() ?: null,
            default => null,
        };

        return $class !== null && $class->hasMethod($name[1]) ? $class->getMethod($name[1]) : null;
    }
}
