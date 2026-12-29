<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

use OrillaCartExtensions\Scripting\Application\Nodes\AssertStatement;
use OrillaCartExtensions\Scripting\Application\Nodes\Assign;
use OrillaCartExtensions\Scripting\Application\Nodes\At;
use OrillaCartExtensions\Scripting\Application\Nodes\Binary;
use OrillaCartExtensions\Scripting\Application\Nodes\Block;
use OrillaCartExtensions\Scripting\Application\Nodes\Body;
use OrillaCartExtensions\Scripting\Application\Nodes\CallFunction;
use OrillaCartExtensions\Scripting\Application\Nodes\Choose;
use OrillaCartExtensions\Scripting\Application\Nodes\Either;
use OrillaCartExtensions\Scripting\Application\Nodes\EmptyMap;
use OrillaCartExtensions\Scripting\Application\Nodes\Expression;
use OrillaCartExtensions\Scripting\Application\Nodes\ExpressionStatement;
use OrillaCartExtensions\Scripting\Application\Nodes\FailExpression;
use OrillaCartExtensions\Scripting\Application\Nodes\FailStatement;
use OrillaCartExtensions\Scripting\Application\Nodes\FilterCall;
use OrillaCartExtensions\Scripting\Application\Nodes\ForLoop;
use OrillaCartExtensions\Scripting\Application\Nodes\Functions;
use OrillaCartExtensions\Scripting\Application\Nodes\Get;
use OrillaCartExtensions\Scripting\Application\Nodes\HostCall;
use OrillaCartExtensions\Scripting\Application\Nodes\IfElse;
use OrillaCartExtensions\Scripting\Application\Nodes\Invoke;
use OrillaCartExtensions\Scripting\Application\Nodes\Jump;
use OrillaCartExtensions\Scripting\Application\Nodes\Lambda;
use OrillaCartExtensions\Scripting\Application\Nodes\Let;
use OrillaCartExtensions\Scripting\Application\Nodes\ListOf;
use OrillaCartExtensions\Scripting\Application\Nodes\MapOf;
use OrillaCartExtensions\Scripting\Application\Nodes\Nothing;
use OrillaCartExtensions\Scripting\Application\Nodes\ReturnValue;
use OrillaCartExtensions\Scripting\Application\Nodes\Set;
use OrillaCartExtensions\Scripting\Application\Nodes\Statement;
use OrillaCartExtensions\Scripting\Application\Nodes\TestCall;
use OrillaCartExtensions\Scripting\Application\Nodes\TryCatch;
use OrillaCartExtensions\Scripting\Application\Nodes\Unary;
use OrillaCartExtensions\Scripting\Application\Nodes\Value;
use OrillaCartExtensions\Scripting\Application\Nodes\Variable;
use OrillaCartExtensions\Scripting\Application\Nodes\WhileLoop;
use OrillaCartExtensions\Scripting\Domain\Ops;

/**
 * Makes a prepared program (the Compiler's plain data) ready to run (design 82): each operation becomes an object
 * of its kind (Nodes), called with the run's context and the function's frame, each calling its parts'. Nothing is
 * written as PHP, evaluated or included: an operation is one of the kinds below, a filter or a test one of the
 * language's, an operator one of OPERATORS, a name one the language allows; anything else is refused, so data that
 * is not a program the Compiler made gives a refusal, never code.
 *
 * What a script does is in Ops for values and operators, and in the Context for the budget, the debugger and the
 * host. The nodes call them: a step at each call and each pass of a loop, the line at each statement, a host
 * function through the context by the name the checked script wrote.
 *
 * The nodes are made once for a program and take the run's context when they run: a program is made at most once a
 * request, when a function of it is first called, and run as often as the shop asks.
 */
final class Engine
{
    public const array OPERATORS = ['or', 'and', '==', '!=', '<', '>', '<=', '>=', 'in', 'not in', 'starts with', 'ends with', 'matches', '..', '+', '-', '~', '*', '/', '//', '%', '**', '??'];

    private Functions $functions;

    /**
     * Whether the blocks of the function being made make their variables new each time they run: only a function
     * that makes functions needs that, for they share its variables; any other sets them in place, one cell each.
     */
    private bool $fresh = true;

    private function __construct()
    {
        $this->functions = new Functions();
    }

    /**
     * @param array<mixed> $prepared what the Compiler made: `manifest` and `functions`
     *
     * @throws \UnexpectedValueException when it is not a program the Compiler makes; for its functions, when they are
     *                                   first asked for (Program::ready())
     */
    public static function program(array $prepared): Program
    {
        $manifest = $prepared['manifest'] ?? null;
        $functions = $prepared['functions'] ?? null;
        if (!\is_array($manifest) || !array_is_list($manifest) || !\is_array($functions)) {
            throw new \UnexpectedValueException('Not a prepared program');
        }

        /** @var list<array{kind: string, words: list<string>, name: ?string, props: array<string, mixed>, functions: array<string, string>, nested: list<array<string, mixed>>, handler: ?string}> $manifest */
        return new Program($manifest, static fn(): array => new self()->functions($functions));
    }

    /**
     * @param array<mixed> $functions
     *
     * @return array<string, Body>
     */
    private function functions(array $functions): array
    {
        foreach ($functions as $name => $function) {
            if (!\is_string($name) || preg_match('/^(?:fn_[A-Za-z_][A-Za-z0-9_]*|m_[0-9]+)\z/', $name) !== 1) {
                throw new \UnexpectedValueException('Not a function of a prepared program');
            }
            $this->functions->add($name, $this->body(self::map($function)));
        }

        return $this->functions->all();
    }

    /** @param array<mixed> $function */
    private function body(array $function): Body
    {
        $outer = $this->fresh;
        $this->fresh = self::makesFunctions($function['body'] ?? null);
        try {
            return $this->made($function);
        } finally {
            $this->fresh = $outer;
        }
    }

    /** Whether the statements given make a function anywhere: an `fn` expression, at any depth. */
    private static function makesFunctions(mixed $part): bool
    {
        if (!\is_array($part)) {
            return false;
        }
        if (($part[0] ?? null) === 'fn') {
            return true;
        }

        return array_any($part, self::makesFunctions(...));
    }

    /** @param array<mixed> $function */
    private function made(array $function): Body
    {
        $params = [];
        foreach (self::items($function['params'] ?? null) as $param) {
            $param = self::items($param);
            $params[] = [self::name($param[0] ?? null), ($param[1] ?? null) === true, self::scalar($param[2] ?? null)];
        }

        return new Body(
            self::text($function['label'] ?? null),
            self::integer($function['line'] ?? null),
            $params,
            array_map(self::name(...), self::items($function['locals'] ?? null)),
            $this->statements($function['body'] ?? null),
        );
    }

    /** @return list<Statement> */
    private function statements(mixed $statements): array
    {
        return array_map(fn(mixed $statement): Statement => $this->statement(self::items($statement)), self::items($statements));
    }

    private function block(mixed $block): Block
    {
        $block = self::map($block);

        $fresh = array_map(self::name(...), self::items($block['fresh'] ?? null));

        return new Block($this->fresh ? $fresh : [], $this->statements($block['body'] ?? null));
    }

    /** @param list<mixed> $s */
    private function statement(array $s): Statement
    {
        $at = new At(self::integer($s[1] ?? null), ($s[2] ?? null) === null ? null : array_map(self::name(...), self::items($s[2])));

        return match (self::text($s[0] ?? null)) {
            'let' => new Let($at, self::name($s[3] ?? null), $this->expr($s[4] ?? null)),
            'set' => new Set($at, self::name($s[3] ?? null), $this->expr($s[4] ?? null)),
            'assign' => new Assign($at, self::name($s[3] ?? null), array_map(function (mixed $part): string|Expression {
                $part = self::items($part);

                return ($part[0] ?? null) === true ? $this->expr($part[1] ?? null) : self::text($part[1] ?? null);
            }, self::items($s[4] ?? null)), $this->expr($s[5] ?? null)),
            'nothing' => new Nothing($at),
            'if' => new IfElse($at, array_map(function (mixed $branch): array {
                $branch = self::items($branch);

                return [$this->expr($branch[0] ?? null), self::integer($branch[1] ?? null), $this->block($branch[2] ?? null)];
            }, self::items($s[3] ?? null)), ($s[4] ?? null) === null ? null : $this->block($s[4])),
            'for' => new ForLoop($at, $this->expr($s[3] ?? null), ($s[4] ?? null) === null ? null : self::name($s[4]), self::name($s[5] ?? null), $this->block($s[6] ?? null)),
            'while' => new WhileLoop($at, $this->expr($s[3] ?? null), $this->block($s[4] ?? null)),
            'return' => new ReturnValue($at, ($s[3] ?? null) === null ? null : $this->expr($s[3])),
            'break' => new Jump($at, Statement::BREAK),
            'continue' => new Jump($at, Statement::CONTINUE),
            'try' => new TryCatch($at, $this->block($s[3] ?? null), ($s[4] ?? null) === null ? null : self::name($s[4]), $this->block($s[5] ?? null)),
            'fail' => new FailStatement($at, $this->expr($s[3] ?? null)),
            'assert' => new AssertStatement($at, $this->expr($s[3] ?? null), ($s[4] ?? null) === null ? null : $this->expr($s[4])),
            'expr' => new ExpressionStatement($at, $this->expr($s[3] ?? null)),
            default => throw new \UnexpectedValueException('Not a statement of a prepared program'),
        };
    }

    private function expr(mixed $e): Expression
    {
        $e = self::items($e);

        return match (self::text($e[0] ?? null)) {
            'value' => new Value(self::scalar($e[1] ?? null)),
            'nil' => new Value(null),
            'empty_map' => new EmptyMap(),
            'var' => new Variable(self::name($e[1] ?? null)),
            'list' => new ListOf($this->args($e[1] ?? null)),
            'map' => new MapOf(array_map(function (mixed $pair): array {
                $pair = self::items($pair);

                return [($pair[0] ?? null) === true ? $this->expr($pair[1] ?? null) : self::text($pair[1] ?? null), $this->expr($pair[2] ?? null)];
            }, self::items($e[1] ?? null)), ($e[2] ?? null) === true),
            'get' => new Get($this->expr($e[1] ?? null), $this->expr($e[2] ?? null)),
            'filter' => new FilterCall(self::one($e[1] ?? null, Ops::FILTERS), $this->expr($e[2] ?? null), $this->args($e[3] ?? null)),
            'test' => new TestCall(self::one($e[1] ?? null, Ops::TESTS), ($e[2] ?? null) === true, $this->expr($e[3] ?? null), $this->args($e[4] ?? null)),
            'not', 'negative', 'positive' => new Unary(self::text($e[0]), $this->expr($e[1] ?? null)),
            'binary' => new Binary(self::one($e[1] ?? null, self::OPERATORS), $this->expr($e[2] ?? null), $this->expr($e[3] ?? null)),
            'either' => new Either($this->expr($e[1] ?? null), $this->expr($e[2] ?? null)),
            'choose' => new Choose($this->expr($e[1] ?? null), $this->expr($e[2] ?? null), $this->expr($e[3] ?? null)),
            'fn' => $this->lambda(self::map($e[1] ?? null)),
            'fail' => new FailExpression($this->expr($e[1] ?? null)),
            'invoke' => new Invoke($this->expr($e[1] ?? null), $this->args($e[2] ?? null)),
            'function' => new CallFunction($this->functions, self::text($e[1] ?? null), $this->args($e[2] ?? null)),
            'host' => new HostCall(self::text($e[1] ?? null), $this->args($e[2] ?? null)),
            default => throw new \UnexpectedValueException('Not an expression of a prepared program'),
        };
    }

    /** @param array<mixed> $fn */
    private function lambda(array $fn): Lambda
    {
        return new Lambda($this->body($fn), array_map(self::name(...), self::items($fn['captured'] ?? null)));
    }

    /** @return list<Expression> */
    private function args(mixed $args): array
    {
        return array_map($this->expr(...), self::items($args));
    }

    /** @return list<mixed> */
    private static function items(mixed $value): array
    {
        return \is_array($value) && array_is_list($value) ? $value : throw new \UnexpectedValueException('Not a list of a prepared program');
    }

    /** @return array<mixed> */
    private static function map(mixed $value): array
    {
        return \is_array($value) ? $value : throw new \UnexpectedValueException('Not a part of a prepared program');
    }

    private static function text(mixed $value): string
    {
        return \is_string($value) ? $value : throw new \UnexpectedValueException('Not a text of a prepared program');
    }

    /** @param list<string> $known */
    private static function one(mixed $value, array $known): string
    {
        return \is_string($value) && \in_array($value, $known, true) ? $value : throw new \UnexpectedValueException('Not an operation of the language');
    }

    private static function integer(mixed $value): int
    {
        return \is_int($value) ? $value : throw new \UnexpectedValueException('Not a number of a prepared program');
    }

    /** A variable's name, as the language allows one. */
    private static function name(mixed $value): string
    {
        return \is_string($value) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*\z/', $value) === 1 ? $value : throw new \UnexpectedValueException('Not a name of a prepared program');
    }

    private static function scalar(mixed $value): string|int|float|bool|null
    {
        return $value === null || \is_scalar($value) ? $value : throw new \UnexpectedValueException('Not a value of a prepared program');
    }
}
