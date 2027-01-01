<?php

declare(strict_types=1);

namespace ApexDocs\Extractor;

use ReflectionMethod;

/**
 * The statements of one method, as tokens, with what is needed to read them:
 * the resolver for the file they are written in, and for every token whether it
 * runs only in some requests or belongs to a nested closure.
 *
 * Pure PHP - no framework dependency.
 */
final class HandlerBody
{
    private const BRANCHES = [T_IF, T_ELSEIF, T_FOR, T_FOREACH, T_WHILE, T_SWITCH, T_CATCH, T_MATCH];

    /** @var list<bool> */
    private array $conditional = [];

    /** @var list<bool> */
    private array $nested = [];

    /**
     * @param  list<array{0: int, 1: string}>  $tokens
     * @param  bool  $optional  reached through a call that is itself conditional
     */
    private function __construct(
        public readonly ReflectionMethod $method,
        public readonly array $tokens,
        public readonly NameResolver $names,
        private readonly bool $optional,
    ) {
        $this->mark();
    }

    public static function of(ReflectionMethod $method, bool $optional = false): self
    {
        return new self($method, self::statements($method), NameResolver::forMethod($method), $optional);
    }

    public function isConditional(int $index): bool
    {
        return $this->optional || ($this->conditional[$index] ?? false);
    }

    public function isInClosure(int $index): bool
    {
        return $this->nested[$index] ?? false;
    }

    /**
     * The expression starting at $index, up to the `;` that ends it.
     *
     * @return list<array{0: int, 1: string}>
     */
    public function expressionAt(int $index): array
    {
        $rest = array_slice($this->tokens, $index);
        $end = TokenScanner::indexOfTopLevel($rest, TokenScanner::CHAR, ';');

        return $end === null ? [] : array_slice($rest, 0, $end);
    }

    /**
     * What `$name = …;` first assigns in this method, or an empty list.
     *
     * @return list<array{0: int, 1: string}>
     */
    public function assignedTo(string $variable): array
    {
        foreach ($this->tokens as $i => $token) {
            if ($token[0] === T_VARIABLE && $token[1] === $variable && ($this->tokens[$i + 1][1] ?? '') === '=') {
                return $this->expressionAt($i + 2);
            }
        }

        return [];
    }

    /** @return list<array{0: int, 1: string}> */
    private static function statements(ReflectionMethod $method): array
    {
        $tokens = TokenScanner::ofMethod($method);
        $depth = 0;
        $start = null;

        foreach ($tokens as $i => [, $text]) {
            if ($text === '{' || $text === '${') {
                $start ??= $i + 1;
                $depth++;
            } elseif ($text === '}' && --$depth === 0) {
                return array_slice($tokens, (int) $start, $i - (int) $start);
            }
        }

        return [];
    }

    /** Walk the braces once, recording which tokens sit in a branch or a closure. */
    private function mark(): void
    {
        $stack = [];
        $frame = [false, false];
        $parens = 0;
        $branchAt = null;     // paren depth of an `if (`, waiting for its `)`
        $branch = false;      // the next statement or block is conditional
        $closure = false;     // the next block is a function body

        foreach ($this->tokens as [$id, $text]) {
            $this->conditional[] = $frame[0] || $branch;
            $this->nested[] = $frame[1];

            if (in_array($id, self::BRANCHES, true)) {
                $branchAt = $parens;
            } elseif ($id === T_ELSE) {
                $branch = true;
            } elseif ($id === T_FUNCTION) {
                $closure = true;
            } elseif ($text === '(') {
                $parens++;
            } elseif ($text === ')') {
                if (--$parens === $branchAt) {
                    $branch = true;
                    $branchAt = null;
                }
            } elseif ($text === '{' || $text === '${') {
                $stack[] = $frame;
                $frame = [$frame[0] || $branch, $frame[1] || $closure];
                $branch = $closure = false;
            } elseif ($text === '}') {
                $frame = array_pop($stack) ?? [false, false];
                $branch = $closure = false;
            } elseif ($text === ';' && $branchAt === null) {
                $branch = $closure = false;
            }
        }
    }
}
