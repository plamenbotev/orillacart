<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application;

use OrillaCart\Scripting\Domain\Catchable;
use OrillaCart\Scripting\Domain\Ops;

/**
 * The hard gate on generated code: before a compiled class is kept, included or evaluated, its source is read
 * with PHP's own tokenizer and refused unless every token is one the compiler is known to make. The compiler
 * emits a narrow grammar (one class extending CompiledScript, methods named `fn_*`/`m_*`, variables `$v_*`,
 * single-quoted strings, static calls on Ops, calls on `$this->c`) and nothing else may pass: no other class
 * or function, no `new`, `eval`, `include`, backtick, interpolated string, variable variable or inline HTML. An
 * escaping bug in the compiler, or a file planted in the cache folder, then stops here instead of running.
 *
 * Checked after compiling and again before loading, so the sandbox never rests on the compiler alone.
 */
final class GeneratedCodeGate
{
    private const array CLASSES = [
        '\\' . CompiledScript::class => T_EXTENDS,
        '\\' . Ops::class => T_DOUBLE_COLON,
        '\\' . Catchable::class => T_CATCH,
    ];
    private const array OPS_METHODS = ['truthy', 'mapOf', 'get', 'assign', 'eq', 'cmp', 'add', 'sub', 'mul', 'div', 'intdiv', 'mod', 'neg', 'concat', 'in', 'startsWith', 'endsWith', 'range', 'iterable', 'invoke', 'key', 'failure', 'assert', 'filter', 'test', 'pow', 'matches', 'emptyMap'];
    private const array CONTEXT_METHODS = ['step', 'bytes', 'room', 'call', 'enter', 'at', 'on', 'result', 'leave'];
    private const array WORDS = ['strict_types', 'NULL', 'null', 'true', 'false'];
    private const array PUNCTUATION = ['(', ')', '=', ';', '{', '}', ':', '[', ']', ',', '>', '<', '!', '?'];
    private const array KINDS = [
        T_WHITESPACE, T_DECLARE, T_NAMESPACE, T_FINAL, T_CLASS, T_EXTENDS, T_PUBLIC, T_STATIC, T_FUNCTION, T_ARRAY,
        T_RETURN, T_LNUMBER, T_DNUMBER, T_DOUBLE_ARROW, T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_IS_GREATER_OR_EQUAL,
        T_IS_SMALLER_OR_EQUAL, T_IS_EQUAL, T_IS_NOT_EQUAL, T_IS_IDENTICAL, T_IS_NOT_IDENTICAL, T_BOOLEAN_AND,
        T_BOOLEAN_OR, T_COALESCE, T_WHILE, T_IF, T_ELSE, T_ELSEIF, T_CONTINUE, T_BREAK, T_FOREACH, T_AS, T_USE,
        T_ELLIPSIS, T_TRY, T_THROW, T_CATCH, T_FINALLY,
    ];
    private const string COMMENT = '/** Generated from a script package: do not edit. */';

    /**
     * Why the source is refused, or null when every token is one the compiler makes.
     *
     * The tokens are PHP's own, so what passes is what PHP would run, not what a regular expression thinks it
     * sees. Only the first fault is reported; a refusal is a bug or an intrusion, not something to fix in place.
     */
    /** The namespace of a site's classes, the site's id captured. */
    public const string NAMESPACES = '/^OrillaCart\\\\Generated\\\\Scripts\\\\Site(\d+)$/';

    /**
     * @param string|null $site the site whose class this must be; null to accept any site's
     */
    public static function refuse(string $source, ?string $site = null): ?string
    {
        if (!str_starts_with($source, "<?php\n")) {
            return 'the source does not start with the PHP open tag';
        }
        try {
            // Read once as PHP will read it: code PHP cannot parse (an expression too deep for it) is not kept or
            // run. The tokens checked are the plain ones: parsing renames some, and the rules go by the names.
            \PhpToken::tokenize($source, TOKEN_PARSE);
        } catch (\ParseError $e) {
            return 'PHP cannot read it: ' . $e->getMessage();
        }
        $tokens = array_values(\PhpToken::tokenize($source));
        $previous = null;
        $declared = 0;
        foreach ($tokens as $index => $token) {
            if ($token->is(T_WHITESPACE)) {
                continue;
            }
            $fault = self::fault($token, $previous, $index, $tokens, $site);
            if ($fault !== null) {
                return \sprintf('%s at line %d', $fault, $token->line);
            }
            if ($token->is(T_CLASS)) {
                ++$declared;
            }
            $previous = $token;
        }
        if ($declared !== 1) {
            return \sprintf('%d classes declared, not one', $declared);
        }

        return null;
    }

    /**
     * @param list<\PhpToken> $tokens
     */
    private static function fault(\PhpToken $token, ?\PhpToken $previous, int $index, array $tokens, ?string $site): ?string
    {
        $text = $token->text;
        if ($token->is(T_OPEN_TAG)) {
            return $index === 0 ? null : 'a second open tag';
        }
        if ($token->is(T_DOC_COMMENT)) {
            return $text === self::COMMENT ? null : 'a comment the compiler does not write';
        }
        if ($token->is(T_CONSTANT_ENCAPSED_STRING)) {
            return $text[0] === "'" ? null : 'a double-quoted string';
        }
        if ($token->is(T_VARIABLE)) {
            return preg_match('/^\$(this|v_[A-Za-z0-9_]+|t_\d+|e_\d+)$/', $text) === 1 ? null : \sprintf('the variable %s', $text);
        }
        if ($token->is(T_NAME_QUALIFIED)) {
            if ($previous?->is(T_NAMESPACE) !== true || preg_match(self::NAMESPACES, $text, $m) !== 1) {
                return \sprintf('the name %s', $text);
            }

            return $site === null || $m[1] === $site ? null : \sprintf('the namespace of site %s, not site %s', $m[1], $site);
        }
        if ($token->is(T_NAME_FULLY_QUALIFIED)) {
            $where = self::CLASSES[$text] ?? null;
            if ($where === null) {
                return \sprintf('the class %s', $text);
            }
            // CompiledScript only after `extends`, Catchable only after `catch (`, Ops only before `::`.
            $neighbour = $where === T_DOUBLE_COLON ? self::next($tokens, $index) : ($where === T_CATCH ? self::before($tokens, $index, 2) : $previous);
            return $neighbour?->is($where) === true ? null : \sprintf('%s out of place', $text);
        }
        if ($token->is(T_OBJECT_OPERATOR)) {
            // Only `$this->`, `$this->c->` and the caught error's `$e_N->value()`.
            if ($previous?->is(T_VARIABLE) === true && (preg_match('/^\$(this|e_\d+)$/', $previous->text) === 1)) {
                return null;
            }

            return $previous?->text === 'c' ? null : 'a method call on a value';
        }
        if ($token->is(T_STRING)) {
            return self::word($text, $previous);
        }
        if ($token->is(T_DOUBLE_COLON)) {
            return $previous?->text === '\\' . Ops::class ? null : 'a static call not on Ops';
        }
        if ($token->is(T_CLASS)) {
            return $previous?->is(T_FINAL) === true ? null : 'the class keyword out of place';
        }
        if ($token->is(T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG)) {
            // A closure's captured variable, by reference: only as `use (&$v_a, &$v_b)`.
            return self::inUse($tokens, $index) && preg_match('/^\$v_[A-Za-z0-9_]+$/', self::next($tokens, $index)->text ?? '') === 1 ? null : 'a reference out of place';
        }
        if ($token->is(T_UNSET)) {
            // A block's variables made new: only as `unset($v_a, $v_b);`.
            return self::unsetsVariables($tokens, $index) ? null : 'an unset of something but variables';
        }
        if ($token->is(self::KINDS)) {
            return null;
        }
        if ($text === '(' && $previous !== null && self::calls($previous)) {
            // A call by value: `$v_f(…)`, `'passthru'(…)`, `[…](…)`, `(…)(…)`. The compiler calls a closure through
            // Ops::invoke, so a call is only ever to a method or language construct it names.
            return \sprintf('a call of a value after %s', $previous->text);
        }
        if ($token->id === \ord($text[0]) && \strlen($text) === 1 && \in_array($text, self::PUNCTUATION, true)) {
            return null;
        }

        return \sprintf('the token %s (%s)', $token->getTokenName(), $text);
    }

    private static function word(string $text, ?\PhpToken $previous): ?string
    {
        if (\in_array($text, self::WORDS, true)) {
            return null;
        }
        if ($previous?->is(T_CLASS) === true) {
            return preg_match('/^Script_[A-Za-z0-9_]+$/', $text) === 1 ? null : \sprintf('the class name %s', $text);
        }
        if ($previous?->is(T_FUNCTION) === true) {
            return $text === 'manifest' || preg_match('/^(fn_[A-Za-z0-9_]+|m_\d+)$/', $text) === 1 ? null : \sprintf('the method name %s', $text);
        }
        if ($previous?->is(T_DOUBLE_COLON) === true) {
            return \in_array($text, self::OPS_METHODS, true) ? null : \sprintf('Ops::%s', $text);
        }
        if ($previous?->is(T_OBJECT_OPERATOR) === true) {
            $allowed = $text === 'c' || $text === 'value' || \in_array($text, self::CONTEXT_METHODS, true) || preg_match('/^(fn_[A-Za-z0-9_]+|m_\d+)$/', $text) === 1;

            return $allowed ? null : \sprintf('the member %s', $text);
        }

        return \sprintf('the word %s', $text);
    }

    /** Whether `(` after this token would call what the token gives: a variable, a string, a list or an expression. */
    private static function calls(\PhpToken $previous): bool
    {
        if ($previous->is([T_VARIABLE, T_CONSTANT_ENCAPSED_STRING, T_LNUMBER, T_DNUMBER, T_NAME_FULLY_QUALIFIED])) {
            return true;
        }

        return \in_array($previous->text, [')', ']', '}', ...self::WORDS], true);
    }

    /**
     * Whether the token is in a closure's `use (…)` list: back over variables, references and commas to the
     * parenthesis, and `use` before it.
     *
     * @param list<\PhpToken> $tokens
     */
    private static function inUse(array $tokens, int $index): bool
    {
        for ($i = $index - 1; $i >= 0; --$i) {
            $token = $tokens[$i];
            if ($token->is([T_WHITESPACE, T_VARIABLE, T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG]) || $token->text === ',') {
                continue;
            }

            return $token->text === '(' && self::before($tokens, $i, 1)?->is(T_USE) === true;
        }

        return false;
    }

    /**
     * Whether the `unset` at $index is `unset($v_a, …);` and nothing else.
     *
     * @param list<\PhpToken> $tokens
     */
    private static function unsetsVariables(array $tokens, int $index): bool
    {
        $expect = '(';
        for ($i = $index + 1; isset($tokens[$i]); ++$i) {
            $token = $tokens[$i];
            if ($token->is(T_WHITESPACE)) {
                continue;
            }
            if ($expect === 'variable') {
                if (!$token->is(T_VARIABLE) || preg_match('/^\$v_[A-Za-z0-9_]+$/', $token->text) !== 1) {
                    return false;
                }
                $expect = ',)';
            } elseif ($expect === ',)') {
                if ($token->text === ')') {
                    return self::next($tokens, $i)?->text === ';';
                }
                if ($token->text !== ',') {
                    return false;
                }
                $expect = 'variable';
            } else {
                if ($token->text !== '(') {
                    return false;
                }
                $expect = 'variable';
            }
        }

        return false;
    }

    /** @param list<\PhpToken> $tokens */
    private static function next(array $tokens, int $index): ?\PhpToken
    {
        for ($i = $index + 1; isset($tokens[$i]); ++$i) {
            if (!$tokens[$i]->is(T_WHITESPACE)) {
                return $tokens[$i];
            }
        }

        return null;
    }

    /** @param list<\PhpToken> $tokens */
    private static function before(array $tokens, int $index, int $steps): ?\PhpToken
    {
        for ($i = $index - 1; $i >= 0; --$i) {
            if (!$tokens[$i]->is(T_WHITESPACE) && --$steps === 0) {
                return $tokens[$i];
            }
        }

        return null;
    }

    /**
     * The fully qualified class a compiled source declares; null when it declares none. A store loads a key's
     * source only for the class asked for: one moved from another key declares another class.
     */
    public static function declares(string $source): ?string
    {
        if (preg_match('/^namespace\s+([A-Za-z0-9_\\\\]+);/m', $source, $namespace) !== 1 || preg_match('/^(?:final\s+)?class\s+([A-Za-z0-9_]+)/m', $source, $class) !== 1) {
            return null;
        }

        return $namespace[1] . '\\' . $class[1];
    }
}
