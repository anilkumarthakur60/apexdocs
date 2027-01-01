<?php

declare(strict_types=1);

namespace ApexDocs\Bridge\Laravel;

use ApexDocs\Extractor\HandlerBody;
use ApexDocs\Extractor\HandlerReader;
use ApexDocs\Extractor\NameResolver;
use ApexDocs\Extractor\PropertyClassReader;
use ApexDocs\Extractor\TokenScanner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\In;
use Illuminate\Validation\Rules\Password;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Reads the validation an action performs without a type-hinted FormRequest:
 *
 *   $request->validate([...])            request()->validate([...])
 *   $this->validate($request, [...])     Validator::make($request->all(), [...])
 *   resolve($this->storeRequest)         app(StoreUserRequest::class)
 *
 * The source is read and never run. A rule that depends on a runtime value is
 * left out while its neighbours are kept, so a field is described as far as the
 * code allows and never by a guess.
 */
final class InlineRuleReader
{
    /** Stands in for text only known at runtime; cannot occur in a rule. */
    private const UNKNOWN = "\0";

    private const WHOLE_INPUT = ['all', 'input', 'post', 'json', 'only', 'except'];

    /** @var list<HandlerBody> */
    private array $bodies;

    public function __construct(private readonly ReflectionClass $controller, ReflectionMethod $handler)
    {
        $this->bodies = HandlerReader::bodies($controller, $handler);
    }

    /** @return array<string, mixed> field => rules, as FormRequest::rules() would give them */
    public function rules(): array
    {
        $all = [];

        foreach ($this->bodies as $body) {
            foreach (array_keys($body->tokens) as $i) {
                foreach ($this->arrayFrom($this->rulesArgument($body, $i), $body) as $field => $rules) {
                    if ($body->isConditional($i)) {
                        $rules = ['sometimes', ...(is_array($rules) ? $rules : [$rules])];
                    }
                    $all[$field] ??= $rules;
                }
            }
        }

        return $all;
    }

    /**
     * The FormRequest the action resolves by class name. When the nearest method
     * that mentions one mentions several, which applies is unknown.
     *
     * @return class-string<FormRequest>|null
     */
    public function formRequest(): ?string
    {
        $properties = PropertyClassReader::forClass($this->controller);

        foreach ($this->bodies as $body) {
            $found = [];
            foreach ($body->tokens as $i => [, $text]) {
                $class = TokenScanner::classConstant($body->tokens, $i);
                if ($class !== null) {
                    $found[] = $body->names->resolve($class);
                } elseif ($text === '$this' && ($body->tokens[$i + 3][1] ?? '') !== '(') {
                    $found[] = $properties[$body->tokens[$i + 2][1] ?? ''] ?? '';
                }
            }
            $found = array_values(array_unique(array_filter(
                $found,
                static fn (string $class): bool => is_subclass_of($class, FormRequest::class),
            )));
            if ($found !== []) {
                return count($found) === 1 ? $found[0] : null;
            }
        }

        return null;
    }

    /**
     * The rules argument of a validation call on the request whose method name
     * is at $i, or an empty list when there is no such call there.
     *
     * @return list<array{0: int, 1: string}>
     */
    private function rulesArgument(HandlerBody $body, int $i): array
    {
        $tokens = $body->tokens;
        if ($tokens[$i][0] !== T_STRING || ($tokens[$i + 1][1] ?? '') !== '(') {
            return [];
        }

        $name = strtolower($tokens[$i][1]);
        $operator = $tokens[$i - 1][0] ?? 0;
        $arguments = TokenScanner::arguments(array_slice($tokens, $i));

        if ($operator === T_OBJECT_OPERATOR) {
            if (! in_array($name, ['validate', 'validatewithbag'], true)) {
                return [];
            }
            $onController = ($tokens[$i - 2][1] ?? '') === '$this';
            if ($onController ? ! $this->isRequest($arguments[0] ?? [], $body) : ! $this->followsRequest($body, $i - 1)) {
                return [];
            }

            return self::argument($arguments, $onController || $name === 'validatewithbag' ? 1 : 0);
        }

        $isValidator = $operator === T_DOUBLE_COLON
            ? in_array($name, ['make', 'validate'], true) && $body->names->resolve($tokens[$i - 2][1]) === Validator::class
            : $name === 'validator' && ! in_array($operator, [T_FUNCTION, T_NEW], true);

        return $isValidator && $this->isRequestInput($arguments[0] ?? [], $body) ? self::argument($arguments, 1) : [];
    }

    /**
     * @param  list<list<array{0: int, 1: string}>>  $arguments
     * @return list<array{0: int, 1: string}>
     */
    private static function argument(array $arguments, int $position): array
    {
        foreach ($arguments as $argument) {
            if (($argument[0][1] ?? '') === 'rules' && ($argument[1][1] ?? '') === ':') {
                return array_slice($argument, 2);
            }
        }

        return $arguments[$position] ?? [];
    }

    private function followsRequest(HandlerBody $body, int $operator): bool
    {
        $before = array_slice($body->tokens, 0, $operator);

        return $this->isRequest(array_slice($before, -1), $body) || $this->isRequest(array_slice($before, -3), $body);
    }

    /**
     * `$request`, or the `request()` helper.
     *
     * @param  list<array{0: int, 1: string}>  $tokens
     */
    private function isRequest(array $tokens, HandlerBody $body): bool
    {
        if (count($tokens) === 3) {
            return strtolower($tokens[0][1]) === 'request' && $tokens[1][1] === '(' && $tokens[2][1] === ')';
        }
        if (count($tokens) !== 1 || $tokens[0][0] !== T_VARIABLE) {
            return false;
        }

        foreach ($body->method->getParameters() as $parameter) {
            if ('$'.$parameter->getName() === $tokens[0][1]) {
                $type = $parameter->getType();

                return $type === null
                    ? $tokens[0][1] === '$request'
                    : $type instanceof ReflectionNamedType && is_a($type->getName(), Request::class, true);
            }
        }

        return $tokens[0][1] === '$request';
    }

    /**
     * `$request->all()` and the like: the input itself, not one value of it.
     *
     * @param  list<array{0: int, 1: string}>  $tokens
     */
    private function isRequestInput(array $tokens, HandlerBody $body): bool
    {
        $operator = TokenScanner::indexOfTopLevel($tokens, T_OBJECT_OPERATOR);
        if ($operator === null || ! $this->isRequest(array_slice($tokens, 0, $operator), $body)) {
            return false;
        }

        $method = strtolower($tokens[$operator + 1][1] ?? '');
        $hasArguments = ($tokens[$operator + 3][1] ?? '') !== ')';

        return in_array($method, self::WHOLE_INPUT, true)
            && $hasArguments === in_array($method, ['only', 'except'], true);
    }

    /**
     * The rules an expression builds: a literal, a variable assigned one, or a
     * controller method returning one.
     *
     * @param  list<array{0: int, 1: string}>  $tokens
     * @return array<string, mixed>
     */
    private function arrayFrom(array $tokens, HandlerBody $body, int $depth = 0): array
    {
        $tokens = TokenScanner::unwrap($tokens);
        if ($tokens === [] || $depth > 3) {
            return [];
        }

        if (count($tokens) === 1 && $tokens[0][0] === T_VARIABLE) {
            return $this->arrayFrom($body->assignedTo($tokens[0][1]), $body, $depth + 1);
        }

        $method = TokenScanner::methodCallOnThis($tokens);
        if ($method !== null && $this->controller->hasMethod($method)) {
            $called = HandlerBody::of($this->controller->getMethod($method));
            foreach ($called->tokens as $i => [$id]) {
                if ($id === T_RETURN && ! $called->isInClosure($i)) {
                    return $this->arrayFrom($called->expressionAt($i + 1), $called, $depth + 1);
                }
            }

            return [];
        }

        $cursor = 0;
        $elements = TokenScanner::arrayElements($tokens, $cursor);
        if ($elements === null || $cursor !== count($tokens) - 1) {
            return [];
        }

        $rules = [];
        foreach ($elements as $element) {
            if ($element[0][0] === T_ELLIPSIS) {
                $rules = array_merge($rules, $this->arrayFrom(array_slice($element, 1), $body, $depth + 1));

                continue;
            }
            $arrow = TokenScanner::indexOfTopLevel($element, T_DOUBLE_ARROW);
            $field = $arrow === null ? null : $this->text(array_slice($element, 0, $arrow), $body->names);
            if (is_string($field) && ! str_contains($field, self::UNKNOWN)) {
                $rules[$field] = $this->value(array_slice($element, $arrow + 1), $body->names) ?? [];
            }
        }

        return $rules;
    }

    /**
     * One field's rules in the form RuleParser takes, or null when unreadable.
     *
     * @param  list<array{0: int, 1: string}>  $tokens
     */
    private function value(array $tokens, NameResolver $names): mixed
    {
        $tokens = TokenScanner::unwrap($tokens);
        $cursor = 0;
        $elements = TokenScanner::arrayElements($tokens, $cursor);

        if ($elements !== null && $cursor === count($tokens) - 1) {
            return array_values(array_filter(
                array_map(fn (array $element): mixed => $this->value($element, $names), $elements),
                static fn (mixed $rule): bool => $rule !== null,
            ));
        }

        $text = $this->text($tokens, $names);
        if ($text === null) {
            return $this->ruleObject($tokens, $names);
        }

        // 'required|exists:'.$table keeps `required` and drops the rest.
        $known = array_filter(explode('|', $text), static fn (string $rule): bool => ! str_contains($rule, self::UNKNOWN));

        return $known === [] ? null : implode('|', $known);
    }

    /**
     * A string expression, with {@see UNKNOWN} in place of each runtime part.
     * Null when no part of it is text.
     *
     * @param  list<array{0: int, 1: string}>  $tokens
     */
    private function text(array $tokens, NameResolver $names): ?string
    {
        $text = '';
        $readable = false;

        while ($tokens !== []) {
            $dot = TokenScanner::indexOfTopLevel($tokens, TokenScanner::CHAR, '.') ?? count($tokens);
            $part = $this->literal(array_slice($tokens, 0, $dot), $names);
            $readable = $readable || $part !== null;
            $text .= $part ?? self::UNKNOWN;
            $tokens = array_slice($tokens, $dot + 1);
        }

        return $readable ? $text : null;
    }

    /** @param list<array{0: int, 1: string}> $tokens */
    private function literal(array $tokens, NameResolver $names): ?string
    {
        $tokens = TokenScanner::unwrap($tokens);

        if (count($tokens) === 1 && in_array($tokens[0][0], [T_LNUMBER, T_DNUMBER], true)) {
            return $tokens[0][1];
        }
        if (($string = TokenScanner::literalKey($tokens)) !== null) {
            return $string;
        }

        // "exists:{$table},id"
        if (count($tokens) > 2 && $tokens[0][1] === '"' && end($tokens)[1] === '"') {
            return implode('', array_map(
                static fn (array $token): string => $token[0] === T_ENCAPSED_AND_WHITESPACE ? $token[1] : self::UNKNOWN,
                array_slice($tokens, 1, -1),
            ));
        }

        $value = TokenScanner::constantValue($tokens, $names);

        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : null;
    }

    /**
     * The rule objects whose meaning is in their literal arguments.
     *
     * @param  list<array{0: int, 1: string}>  $tokens
     */
    private function ruleObject(array $tokens, NameResolver $names): mixed
    {
        $isNew = ($tokens[0][0] ?? 0) === T_NEW;
        $name = TokenScanner::name($tokens, $isNew ? 1 : 0);
        if ($name === null || (! $isNew && ($tokens[1][0] ?? 0) !== T_DOUBLE_COLON)) {
            return null;
        }

        $class = $names->resolve($name);
        $factory = $isNew ? '' : strtolower($tokens[2][1] ?? '');
        $argument = TokenScanner::argument($tokens, 0);

        if (($class === Rule::class && $factory === 'enum') || ($isNew && $class === Enum::class)) {
            $enum = TokenScanner::classConstant($argument, 0);

            return $enum === null ? null : new Enum($names->resolve($enum));
        }

        if (($class === Rule::class && $factory === 'in') || ($isNew && $class === In::class)) {
            $values = $this->value($argument, $names);
            $cursor = 0;
            $elements = TokenScanner::arrayElements($argument, $cursor);
            // A list with an unreadable member is not the full list of choices.
            $complete = is_array($values) && $elements !== null && count($values) === count($elements)
                && array_filter($values, 'is_string') === $values;

            return $complete ? 'in:'.implode(',', $values) : null;
        }

        if ($class === Password::class) {
            $min = $factory === 'min' || $isNew ? $this->literal($argument, $names) : null;

            return $min === null ? 'string' : 'string|min:'.$min;
        }

        return null;
    }
}
