<?php

declare(strict_types=1);

namespace ApexDocs\Extractor;

use ReflectionClass;
use ReflectionMethod;

/**
 * The API resources a handler returns, read from its `return` statements.
 *
 * Needed where the declared type says too little: `JsonResponse`, the bare
 * `JsonResource` of a base controller, or a union of the two. Only a resource
 * that IS the response counts. One nested in a payload, as in
 * `response()->json(['user' => new UserResource($user)])`, is not reported.
 *
 * Laravel's classes are referred to by name only, so this stays free of any
 * framework dependency.
 *
 * @phpstan-type Returned array{class: string, collection: bool, paginated: bool, wrapped: bool, status: int}
 */
final class ResourceReturnReader
{
    public const JSON_RESOURCE = 'Illuminate\Http\Resources\Json\JsonResource';

    /** Calls on a resource or its response that leave the payload as it is. */
    private const NEUTRAL_CALLS = ['response', 'toresponse', 'setstatuscode', 'header', 'withheaders', 'withcookie', 'cookie'];

    /** @var array<string, string> */
    private array $properties;

    /** @var array<string, true> */
    private array $seen = [];

    private function __construct(private readonly ReflectionClass $controller)
    {
        $this->properties = PropertyClassReader::forClass($controller);
    }

    /** @return list<Returned> distinct, in source order */
    public static function read(ReflectionClass $controller, ReflectionMethod $handler): array
    {
        return (new self($controller))->fromMethod($handler);
    }

    /** @return list<Returned> */
    private function fromMethod(ReflectionMethod $method): array
    {
        $key = $method->class.'::'.$method->name;
        if (isset($this->seen[$key]) || $method->getFileName() === false) {
            return [];
        }
        $this->seen[$key] = true;

        $body = HandlerBody::of($method);
        $found = [];

        foreach ($body->tokens as $i => [$id]) {
            if ($id !== T_RETURN || $body->isInClosure($i)) {
                continue;
            }
            $expression = $body->expressionAt($i + 1);
            $called = HandlerReader::calledAt($this->controller, $body, $i + 1);

            if ($called !== null && self::isWholeCall($expression, 3)) {
                array_push($found, ...$this->fromMethod($called));
            } elseif (($returned = $this->fromExpression($expression, $body)) !== null) {
                $found[] = $returned;
            }
        }

        return array_values(array_unique($found, SORT_REGULAR));
    }

    /**
     * @param  list<array{0: int, 1: string}>  $tokens
     * @return Returned|null
     */
    private function fromExpression(array $tokens, HandlerBody $body): ?array
    {
        if ($tokens === []) {
            return null;
        }

        if ($tokens[0][1] === '(') {
            $end = self::closing($tokens, 0);

            return $end === null ? null : $this->chained(
                $this->fromExpression(array_slice($tokens, 1, $end - 1), $body),
                array_slice($tokens, $end + 1),
                $body,
            );
        }

        // response()->json(<resource>, <status>) encodes the resource itself,
        // which skips the `data` key Laravel adds to a resource response.
        if (strtolower($tokens[0][1]) === 'response' && ($tokens[4][1] ?? '') === 'json') {
            $end = self::closing($tokens, 5);
            $arguments = TokenScanner::arguments(array_slice($tokens, 4));
            $returned = $this->fromExpression($arguments[0] ?? [], $body);
            if ($end === null || $returned === null) {
                return null;
            }
            $returned['wrapped'] = false;
            $returned['status'] = isset($arguments[1]) ? $this->status($arguments[1], $body) : 200;

            return $this->chained($returned, array_slice($tokens, $end + 1), $body);
        }

        $isNew = $tokens[0][0] === T_NEW;
        $start = $isNew ? 1 : 0;
        [$class, $next] = $this->classAt($tokens, $start, $body);
        if ($class === null || ! is_a($class, self::JSON_RESOURCE, true) || (new ReflectionClass($class))->isAbstract() || $class === self::JSON_RESOURCE) {
            return null;
        }

        $collection = false;
        if (! $isNew) {
            $factory = strtolower($tokens[$next + 1][1] ?? '');
            if (($tokens[$next][0] ?? 0) !== T_DOUBLE_COLON || ! in_array($factory, ['make', 'collection'], true)) {
                return null;
            }
            $collection = $factory === 'collection';
            $next += 2;
        }

        $end = ($tokens[$next][1] ?? '') === '(' ? self::closing($tokens, $next) : $next - 1;
        if ($end === null) {
            return null;
        }

        return $this->chained([
            'class' => $class,
            'collection' => $collection,
            'paginated' => $collection && self::paginates($body),
            'wrapped' => true,
            'status' => 200,
        ], array_slice($tokens, $end + 1), $body);
    }

    /**
     * Apply the `->call(…)`s after a resource. An unfamiliar one may change the
     * payload, so it makes the whole expression unknown.
     *
     * @param  Returned|null  $returned
     * @param  list<array{0: int, 1: string}>  $chain
     * @return Returned|null
     */
    private function chained(?array $returned, array $chain, HandlerBody $body): ?array
    {
        while ($returned !== null && $chain !== []) {
            $call = strtolower($chain[1][1] ?? '');
            $end = ($chain[2][1] ?? '') === '(' ? self::closing($chain, 2) : null;

            if ($chain[0][0] !== T_OBJECT_OPERATOR || $end === null || ! in_array($call, self::NEUTRAL_CALLS, true)) {
                return null;
            }
            if ($call === 'setstatuscode') {
                $returned['status'] = $this->status(TokenScanner::argument($chain, 0), $body);
            }
            $chain = array_slice($chain, $end + 1);
        }

        return $returned;
    }

    /**
     * The class written at $index: a name, `$this->property`, or a variable
     * assigned from either. Returned with the index after it.
     *
     * @param  list<array{0: int, 1: string}>  $tokens
     * @return array{0: string|null, 1: int}
     */
    private function classAt(array $tokens, int $index, HandlerBody $body): array
    {
        if (($tokens[$index][0] ?? 0) === T_VARIABLE) {
            if ($tokens[$index][1] === '$this') {
                return [$this->properties[$tokens[$index + 2][1] ?? ''] ?? null, $index + 3];
            }
            $assigned = $body->assignedTo($tokens[$index][1]);
            $class = TokenScanner::classConstant($assigned, 0);
            if ($class !== null && count($assigned) === 3) {
                return [$body->names->resolve($class), $index + 1];
            }
            $isProperty = count($assigned) === 3 && $assigned[0][1] === '$this';

            return [$isProperty ? ($this->properties[$assigned[2][1]] ?? null) : null, $index + 1];
        }

        $name = TokenScanner::name($tokens, $index);

        return [$name === null ? null : $body->names->resolve($name), $index + 1];
    }

    /** @param list<array{0: int, 1: string}> $tokens */
    private function status(array $tokens, HandlerBody $body): int
    {
        $status = count($tokens) === 1 && $tokens[0][0] === T_LNUMBER
            ? (int) $tokens[0][1]
            : TokenScanner::constantValue($tokens, $body->names);

        return is_int($status) ? $status : 200;
    }

    private static function paginates(HandlerBody $body): bool
    {
        foreach ($body->tokens as [$id, $text]) {
            if ($id === T_STRING && stripos($text, 'paginate') !== false) {
                return true;
            }
        }

        return false;
    }

    /** @param list<array{0: int, 1: string}> $tokens */
    private static function isWholeCall(array $tokens, int $open): bool
    {
        return self::closing($tokens, $open) === count($tokens) - 1;
    }

    /** @param list<array{0: int, 1: string}> $tokens */
    private static function closing(array $tokens, int $open): ?int
    {
        $inside = array_slice($tokens, $open + 1);
        $depth = 0;
        foreach ($inside as $i => [, $text]) {
            if (in_array($text, ['(', '[', '{', '${', '#['], true)) {
                $depth++;
            } elseif (in_array($text, [')', ']', '}'], true) && --$depth < 0) {
                return $open + 1 + $i;
            }
        }

        return null;
    }
}
