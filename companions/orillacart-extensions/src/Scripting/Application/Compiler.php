<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

use OrillaCartExtensions\Scripting\Application\Dto\Compiled;
use OrillaCartExtensions\Scripting\Application\Dto\Finding;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Domain\Ast\AssertStmt;
use OrillaCartExtensions\Scripting\Domain\Ast\AssignStmt;
use OrillaCartExtensions\Scripting\Domain\Ast\Binary;
use OrillaCartExtensions\Scripting\Domain\Ast\BreakStmt;
use OrillaCartExtensions\Scripting\Domain\Ast\Call;
use OrillaCartExtensions\Scripting\Domain\Ast\ContinueStmt;
use OrillaCartExtensions\Scripting\Domain\Ast\Declaration;
use OrillaCartExtensions\Scripting\Domain\Ast\Expr;
use OrillaCartExtensions\Scripting\Domain\Ast\ExprStmt;
use OrillaCartExtensions\Scripting\Domain\Ast\FailExpr;
use OrillaCartExtensions\Scripting\Domain\Ast\FailStmt;
use OrillaCartExtensions\Scripting\Domain\Ast\Filter;
use OrillaCartExtensions\Scripting\Domain\Ast\FnExpr;
use OrillaCartExtensions\Scripting\Domain\Ast\ForStmt;
use OrillaCartExtensions\Scripting\Domain\Ast\IfStmt;
use OrillaCartExtensions\Scripting\Domain\Ast\Index;
use OrillaCartExtensions\Scripting\Domain\Ast\LetStmt;
use OrillaCartExtensions\Scripting\Domain\Ast\ListLit;
use OrillaCartExtensions\Scripting\Domain\Ast\Literal;
use OrillaCartExtensions\Scripting\Domain\Ast\MapLit;
use OrillaCartExtensions\Scripting\Domain\Ast\Member;
use OrillaCartExtensions\Scripting\Domain\Ast\Name;
use OrillaCartExtensions\Scripting\Domain\Ast\Node;
use OrillaCartExtensions\Scripting\Domain\Ast\Program;
use OrillaCartExtensions\Scripting\Domain\Ast\ReturnStmt;
use OrillaCartExtensions\Scripting\Domain\Ast\Spec;
use OrillaCartExtensions\Scripting\Domain\Ast\Stmt;
use OrillaCartExtensions\Scripting\Domain\Ast\Str;
use OrillaCartExtensions\Scripting\Domain\Ast\Ternary;
use OrillaCartExtensions\Scripting\Domain\Ast\Test;
use OrillaCartExtensions\Scripting\Domain\Ast\TryStmt;
use OrillaCartExtensions\Scripting\Domain\Ast\Unary;
use OrillaCartExtensions\Scripting\Domain\Ast\WhileStmt;
use OrillaCartExtensions\Scripting\Domain\Ops;

/**
 * Turns a parsed package into its prepared program (design 82): plain data, which the Engine makes into PHP
 * closures. No PHP source is made from a script. The declarations are data in its manifest; each function is a
 * tree of operations by name, every operator one of Ops, every host function a call through the context by its
 * name, every loop and call a counted step. The static check runs as it prepares: unknown names and functions,
 * wrong arities, filters and tests that do not exist, permissions the extension did not declare, are findings,
 * and no program is made.
 */
final class Compiler
{
    /** @var list<Finding> */
    private array $findings = [];
    /** @var array<string, array<string, mixed>> the functions, by the name the manifest calls them */
    private array $methods = [];
    private int $methodCount = 0;
    /** @var array<string, string> top-level function name → method */
    private array $topFunctions = [];
    /** @var array<string, array{int, int}> top-level function name → how many arguments it takes, at least and at most */
    private array $topParams = [];
    /** @var array<string, list<mixed>> a constant's name (`let NAME = …` at the top level) → its value's operations */
    private array $constants = [];
    /** @var list<string> the permissions the package declares */
    private array $needs = [];
    /** The size of what is written more than once from one place in the source: see grows(). */
    private int $grown = 0;
    private const int MOST_GROWN = 4 * 1024 * 1024;

    /** How a declaration keeps an amount written money("9.00"): a map of this one key, the amount as text. */
    public const string MONEY = '$money';

    /** Compiling a test's body, where the functions that make what a test needs ask no permission. */
    private bool $inTest = false;
    /** @var list<array{text: string, plural: ?string, context: string, line: int}> what the calls of WORDS mark for translation */
    private array $words = [];
    /** The debug build (design 71): every statement gives the debugger its variables. */
    private bool $debug = false;

    /**
     * The functions that translate words (design 57), with the arguments that are the words: the text, the plural,
     * the context. Each must be written as a string in the call, so the words can be listed for a translator.
     */
    public const array WORDS = ['__' => [0, null, null], '_x' => [0, null, 1], '_n' => [0, 1, null], '_nx' => [0, 1, 3]];

    /**
     * @param DeclarationRules|null $rules what the declarations may say (the kinds, their functions and options): the
     *                                     shop's by default; null checks only the code
     */
    public function __construct(private readonly HostCatalog $catalog, private readonly ?DeclarationRules $rules = new ExtensionDeclarations()) {}

    /**
     * @param bool $debug the debug build: each statement reports its variables to a recording (design 71)
     */
    public function compile(Program $program, bool $debug = false): Compiled
    {
        $this->debug = $debug;
        $this->findings = [];
        $this->methods = [];
        $this->methodCount = 0;
        $this->topFunctions = [];
        $this->topParams = [];
        $this->constants = [];
        $this->needs = [];
        $this->inTest = false;
        $this->words = [];

        $extension = null;
        $lowered = [];
        $this->grown = 0;
        foreach ($program->declarations as $declaration) {
            if ($declaration->kind === 'fn' && $declaration->name !== null) {
                if (isset($this->topFunctions[$declaration->name])) {
                    $this->finding($declaration, \sprintf('The function "%s" is declared twice', $declaration->name));
                } elseif (isset($lowered[strtolower($declaration->name)])) {
                    // Kept from when functions were PHP methods, which tell names apart by their letters only: an
                    // editor shows two such names as one, and the extensions written since keep to it.
                    $this->finding($declaration, \sprintf('The functions "%s" and "%s" differ only in capital letters: name one of them differently', $lowered[strtolower($declaration->name)], $declaration->name));
                }
                $lowered[strtolower($declaration->name)] = $declaration->name;
                $this->topFunctions[$declaration->name] = 'fn_' . $declaration->name;
                $params = $declaration->handler->params ?? [];
                $this->topParams[$declaration->name] = [\count($params) - \count($declaration->handler->defaults ?? []), \count($params)];
            }
            if ($declaration->kind === 'extension') {
                if ($extension !== null) {
                    $this->finding($declaration, \sprintf('The extension is declared twice: once is enough (the first is at line %d)', $extension->line));
                }
                $extension ??= $declaration;
                $this->needs = self::declaredNeeds($declaration);
            }
        }
        foreach ($this->rules?->check($program) ?? [] as $finding) {
            $this->findings[] = $finding;
        }
        try {
            $manifest = $this->everything($program);
        } catch (\OverflowException) {
            // Said as a finding where it began; the rest is not written.
            $manifest = [];
        }
        if ($this->findings !== []) {
            return new Compiled(null, $this->findings, $this->words);
        }

        return new Compiled(['manifest' => $manifest, 'functions' => $this->methods], [], $this->words);
    }

    /**
     * The constants, the functions and the declarations written out; what is declared, for the manifest.
     *
     * @return list<mixed>
     */
    private function everything(Program $program): array
    {
        foreach ($program->declarations as $declaration) {
            if ($declaration->kind === 'let' && $declaration->name !== null && isset($declaration->props['value'])) {
                $this->constant($declaration, $declaration->name, $declaration->props['value']);
            }
        }
        $manifest = [];
        foreach ($program->declarations as $declaration) {
            if ($declaration->kind === 'let') {
                continue;
            }
            if ($declaration->kind === 'fn' && $declaration->name !== null && $declaration->handler !== null) {
                $this->method($this->topFunctions[$declaration->name], $declaration->handler, $declaration->name);
                continue;
            }
            $manifest[] = $this->declaration($declaration);
        }

        return $manifest;
    }

    /**
     * `extension { needs: { orders: read, customers: [read, create], http: ["api.example"] } }` → orders:read,
     * customers:read, customers:create, http.
     *
     * @return list<string>
     */
    public static function declaredNeeds(Declaration $declaration): array
    {
        $needs = [];
        $map = $declaration->props['needs'] ?? null;
        if (!$map instanceof MapLit) {
            return [];
        }
        foreach ($map->pairs as [$key, $value]) {
            if (!$key instanceof Str) {
                continue;
            }
            if ($key->value === 'http') {
                $needs[] = $key->value;
                continue;
            }
            foreach ($value instanceof ListLit ? $value->items : [$value] as $item) {
                if ($item instanceof Spec) {
                    $needs[] = $key->value . ':' . $item->name;
                } elseif ($item instanceof Str) {
                    $needs[] = $key->value . ':' . $item->value;
                }
            }
        }

        return $needs;
    }

    /**
     * `let NAME = value` at the top level: a value written out, which every function reads by its name. It is
     * written into the code where it is used, so it is the same in every run and nothing changes it.
     */
    private function constant(Declaration $declaration, string $name, Expr $value): void
    {
        if (isset($this->constants[$name])) {
            $this->finding($declaration, \sprintf('The constant "%s" is declared twice', $name));
        } elseif (isset($this->topFunctions[$name])) {
            $this->finding($declaration, \sprintf('"%s" is a function of this file: name the constant differently', $name));
        } elseif ($this->catalog->knows($name)) {
            $this->finding($declaration, \sprintf('"%s" is a function or a namespace of the shop: name the constant differently', $name));
        }
        if (!$this->written($value)) {
            $this->finding($value, 'A constant is a value written out: a number, a string, true, false, null, money("9.00"), a list or a map of those, or an earlier constant');
            $this->constants[$name] = ['nil'];

            return;
        }
        $this->constants[$name] = $this->expr($value, new Scope([]));
    }

    /** Whether an expression is a value written out, with nothing to work out or call but money() of an amount. */
    private function written(Expr $expr): bool
    {
        return match (true) {
            $expr instanceof Literal, $expr instanceof Str => true,
            $expr instanceof Name => isset($this->constants[$expr->name]),
            $expr instanceof Unary => $expr->op === '-' && $expr->operand instanceof Literal,
            $expr instanceof ListLit => array_all($expr->items, $this->written(...)),
            $expr instanceof MapLit => array_all($expr->pairs, fn(array $pair): bool => $pair[0] instanceof Str && $this->written($pair[1])),
            $expr instanceof Call => $expr->callee instanceof Name && $expr->callee->name === 'money' && !isset($this->topFunctions['money']) && $expr->args !== [] && array_all($expr->args, static fn(Expr $arg): bool => $arg instanceof Literal || $arg instanceof Str),
            default => false,
        };
    }

    /**
     * A function's parameters: each its name, and the value it takes when the caller leaves it out, if it has one.
     *
     * @return list<array{0: string, 1: bool, 2: mixed}>
     */
    private function params(FnExpr $fn): array
    {
        $params = [];
        foreach ($fn->params as $param) {
            $default = $fn->defaults[$param] ?? null;
            if ($default === null) {
                $params[] = [$param, false, null];
                continue;
            }
            if (!$default instanceof Str && !$default instanceof Literal) {
                $this->finding($default, \sprintf('The default of "%s" is a value written out: a number (not below zero), a string, true, false or null; work anything else out in the function (%s = %s ?? …)', $param, $param, $param));
                $params[] = [$param, true, null];
                continue;
            }
            $params[] = [$param, true, $default->value];
        }

        return $params;
    }

    /** Whether an expression does anything but work a value out: it calls, fails, or runs a function over items. */
    private function acts(Expr $expr): bool
    {
        return match (true) {
            $expr instanceof Call, $expr instanceof FailExpr => true,
            $expr instanceof Filter => array_any($expr->args, static fn(Expr $arg): bool => $arg instanceof FnExpr) || $this->acts($expr->value) || array_any($expr->args, $this->acts(...)),
            $expr instanceof Binary => $this->acts($expr->left) || $this->acts($expr->right),
            $expr instanceof Unary => $this->acts($expr->operand),
            $expr instanceof Ternary => $this->acts($expr->test) || $this->acts($expr->then) || $this->acts($expr->else),
            $expr instanceof Member => $this->acts($expr->object),
            $expr instanceof Index => $this->acts($expr->object) || $this->acts($expr->key),
            $expr instanceof Test => $this->acts($expr->value) || array_any($expr->args, $this->acts(...)),
            $expr instanceof ListLit => array_any($expr->items, $this->acts(...)),
            $expr instanceof MapLit => array_any($expr->pairs, fn(array $pair): bool => $this->acts($pair[0]) || $this->acts($pair[1])),
            default => false,
        };
    }

    /**
     * @return array<string, mixed> the declaration as the manifest holds it
     */
    private function declaration(Declaration $declaration): array
    {
        $props = [];
        $head = self::label($declaration->kind, $declaration->words, $declaration->name);
        foreach ($declaration->props as $key => $value) {
            $props[$key] = $this->declarative($value, $head . ': ' . $key);
        }
        $functions = [];
        foreach ($declaration->functions as $name => $function) {
            $functions[$name] = $this->method(null, $function, $head . ': ' . $name);
        }

        return [
            'kind' => $declaration->kind,
            'words' => $declaration->words,
            'name' => $declaration->name,
            'props' => $props,
            'functions' => $functions,
            'nested' => array_map($this->declaration(...), $declaration->nested),
            'handler' => $declaration->handler === null ? null : $this->handler($declaration, $head),
        ];
    }

    /** A declaration's handler; a test's is compiled knowing it is one. */
    private function handler(Declaration $declaration, string $head): string
    {
        \assert($declaration->handler !== null);
        $this->inTest = $declaration->kind === 'test';
        try {
            return $this->method(null, $declaration->handler, $head);
        } finally {
            $this->inTest = false;
        }
    }

    /**
     * A declaration as the script names it: `route GET /tickets`, `on order_paid`, `test "totals"`; a name that is
     * not one word in quotes, as written.
     *
     * @param list<string> $words
     */
    public static function label(string $kind, array $words, ?string $name): string
    {
        if ($name !== null && preg_match('#^[A-Za-z0-9_./{}:-]+$#D', $name) !== 1) {
            $name = '"' . $name . '"';
        }

        return implode(' ', array_filter([$kind, ...$words, $name], static fn(?string $part): bool => $part !== null && $part !== ''));
    }

    /** A declaration's value as data: literals, lists, maps, specs, and functions as their method names. */
    private function declarative(Expr $expr, string $label = 'fn'): mixed
    {
        if ($expr instanceof Literal) {
            return $expr->value;
        }
        if ($expr instanceof Str) {
            return $expr->value;
        }
        if ($expr instanceof ListLit) {
            return array_map(fn(Expr $item): mixed => $this->declarative($item, $label), $expr->items);
        }
        if ($expr instanceof MapLit) {
            $map = [];
            foreach ($expr->pairs as [$key, $value]) {
                if (!$key instanceof Str) {
                    $this->finding($key, 'A declaration\'s keys are words or strings');
                    continue;
                }
                if (\array_key_exists($key->value, $map)) {
                    $this->finding($key, \sprintf('"%s" is given twice', $key->value));
                }
                $map[$key->value] = $this->declarative($value, $label . '.' . $key->value);
            }

            return $map;
        }
        if ($expr instanceof Spec) {
            $spec = ['$spec' => $expr->name];
            foreach ($expr->props as $key => $value) {
                $spec[$key] = $this->declarative($value, $label . '.' . $key);
            }

            return $spec;
        }
        if ($expr instanceof FnExpr) {
            return $this->method(null, $expr, $label);
        }
        if ($expr instanceof Unary && $expr->op === '-' && $expr->operand instanceof Literal && is_numeric($expr->operand->value)) {
            return -$expr->operand->value;
        }
        // An amount, as a test's mocked answers give one: money("9.00") is a value, not code.
        if ($expr instanceof Call && $expr->callee instanceof Name && $expr->callee->name === 'money' && \count($expr->args) === 1) {
            $amount = $expr->args[0];
            $text = $amount instanceof Str ? $amount->value : ($amount instanceof Literal && is_numeric($amount->value) ? (string) $amount->value : null);
            if ($text !== null && preg_match('/^-?\d+(\.\d+)?$/D', $text) === 1) {
                return [self::MONEY => $text];
            }
            $this->finding($expr, 'money() in a declaration takes an amount written out: money("9.00")');

            return null;
        }
        $this->finding($expr, 'Declarations take values, not code');

        return null;
    }

    /**
     * Prepares a function of the program; returns the name the manifest calls it by. Every function tells the
     * context where it starts and ends (design 71), so an error says where it happened and what called it.
     *
     * @param string $label the function as the script names it: `price_for`, `on order_paid`, `cart_rule x: check`
     */
    private function method(?string $name, FnExpr $fn, string $label): string
    {
        $name ??= 'm_' . ++$this->methodCount;
        $scope = new Scope($fn->params);
        $body = $this->body($fn->body, $scope);
        $this->methods[$name] = [
            'label' => $label,
            'line' => $fn->line,
            'params' => $this->params($fn),
            'locals' => array_values(array_diff($scope->all(), $fn->params)),
            'captured' => [],
            'body' => $body,
        ];

        return $name;
    }

    /**
     * @param list<Stmt> $statements
     *
     * @return list<list<mixed>>
     */
    private function body(array $statements, Scope $scope): array
    {
        $code = [];
        foreach ($statements as $statement) {
            $code[] = $this->statement($statement, $scope);
        }

        return $code;
    }

    /**
     * The statements of a block (a branch, a loop's body, a try or its catch): what they declare is theirs.
     *
     * Each time the block runs its variables are new ones (`fresh`), which parts them from any function an earlier
     * pass made (functions share the variables they see), so a function made in one pass of a loop keeps that
     * pass's values. A loop's and a catch's own variables are set after that.
     *
     * @param list<Stmt>   $statements
     * @param list<string> $variables  what the block declares before its statements: a loop's, a catch's
     *
     * @return array{fresh: list<string>, body: list<list<mixed>>}
     */
    private function block(array $statements, Scope $scope, array $variables = [], ?Node $at = null): array
    {
        $scope->enterBlock();
        try {
            foreach ($variables as $variable) {
                if ($scope->has($variable) && $at !== null) {
                    $this->finding($at, \sprintf('"%s" is already declared here: name the loop\'s or the catch\'s variable differently', $variable));
                }
                $scope->declare($variable);
            }
            $body = $this->body($statements, $scope);

            return ['fresh' => $scope->blockNames(), 'body' => $body];
        } finally {
            $scope->leaveBlock();
        }
    }

    /**
     * A finding when a filter or a test is given more or fewer arguments than it takes.
     *
     * @param array{int, int} $takes
     */
    private function arity(Node $at, string $what, string $name, int $given, array $takes): void
    {
        [$least, $most] = $takes;
        if ($given >= $least && $given <= $most) {
            return;
        }
        $range = $least === $most ? (string) $least : $least . ' to ' . $most;
        $this->finding($at, \sprintf('The %s "%s" takes %s argument%s, not %d', $what, $name, $range, $most === 1 && $least === 1 ? '' : 's', $given));
    }

    /**
     * A statement: its operation, its line, and in the debug build the variables it gives the debugger, then what
     * the operation takes.
     *
     * @return list<mixed>
     */
    private function statement(Stmt $statement, Scope $scope): array
    {
        $variables = null;
        if ($this->debug) {
            $variables = $scope->declared();
            $this->grows(array_sum(array_map(strlen(...), $variables)) + 4 * \count($variables), $statement);
        }

        return $this->code($statement, $scope, $statement->line, $variables);
    }

    /**
     * @param list<string>|null $vars
     *
     * @return list<mixed>
     */
    private function code(Stmt $statement, Scope $scope, int $line, ?array $vars): array
    {
        if ($statement instanceof LetStmt) {
            if ($scope->has($statement->name)) {
                $this->finding($statement, \sprintf('"%s" is already declared: change it with "%s = …", or name the new one differently', $statement->name, $statement->name));
            }
            // A function may call itself by the name it is given: the name is declared first, and captured by reference.
            if ($statement->value instanceof FnExpr) {
                $scope->declare($statement->name);
            }
            $value = $this->expr($statement->value, $scope);
            $scope->declare($statement->name);

            // A new variable, not the one of this name an earlier block had: a function made there keeps that one.
            return ['let', $line, $vars, $statement->name, $value];
        }
        if ($statement instanceof AssignStmt) {
            return $this->assignment($statement, $scope, $line, $vars);
        }
        if ($statement instanceof IfStmt) {
            $branches = [];
            foreach ($statement->branches as [$test, $body]) {
                // An elif's test is on its own line, which an error in it names.
                $branches[] = [$this->expr($test, $scope), $test->line, $this->block($body, $scope)];
            }

            return ['if', $line, $vars, $branches, $statement->else === null ? null : $this->block($statement->else, $scope)];
        }
        if ($statement instanceof ForStmt) {
            $iterable = $this->expr($statement->iterable, $scope);
            // Into temporaries, then the pass's own variables: foreach would write through a captured reference.
            if ($statement->key !== null && $statement->key === $statement->value) {
                $this->finding($statement, \sprintf('The key and the value are both named "%s": name one of them differently', $statement->key));
            }
            $variables = $statement->key === null ? [$statement->value] : [$statement->key, $statement->value];
            $scope->enterLoop();
            $body = $this->block($statement->body, $scope, $variables, $statement);
            $scope->leaveLoop();

            return ['for', $line, $vars, $iterable, $statement->key, $statement->value, $body];
        }
        if ($statement instanceof WhileStmt) {
            $test = $this->expr($statement->test, $scope);
            $scope->enterLoop();
            $body = $this->block($statement->body, $scope);
            $scope->leaveLoop();

            // The test runs again after each pass: an error in it is at its line, not at the body's last.
            return ['while', $line, $vars, $test, $body];
        }
        if ($statement instanceof ReturnStmt) {
            return ['return', $line, $vars, $statement->value === null ? null : $this->expr($statement->value, $scope)];
        }
        if ($statement instanceof BreakStmt || $statement instanceof ContinueStmt) {
            $word = $statement instanceof BreakStmt ? 'break' : 'continue';
            if (!$scope->inLoop()) {
                $this->finding($statement, \sprintf('"%s" belongs in a loop', $word));
            }

            return [$word, $line, $vars];
        }
        if ($statement instanceof TryStmt) {
            $body = $this->block($statement->body, $scope);
            $handler = $this->block($statement->handler, $scope, $statement->variable === null ? [] : [$statement->variable], $statement);

            return ['try', $line, $vars, $body, $statement->variable, $handler];
        }
        if ($statement instanceof FailStmt) {
            return ['fail', $line, $vars, $this->expr($statement->error, $scope)];
        }
        if ($statement instanceof AssertStmt) {
            return ['assert', $line, $vars, $this->expr($statement->test, $scope), $statement->message === null ? null : $this->expr($statement->message, $scope)];
        }
        if ($statement instanceof ExprStmt) {
            $expr = $statement->expr;
            if (!$this->acts($expr)) {
                $this->finding($statement, match (true) {
                    $expr instanceof Binary && $expr->op === '==' => 'This compares two values and drops the answer: to change a variable write "=", one sign',
                    $expr instanceof Unary && $expr->op !== 'not' => \sprintf('A line cannot start with "%s": to carry a sum on, end the line above with the operator', $expr->op),
                    default => 'This line works a value out and does nothing with it: keep it (let name = …), return it, or take the line out',
                });
            }

            return ['expr', $line, $vars, $this->expr($expr, $scope)];
        }

        throw new \LogicException('Unknown statement ' . $statement::class);
    }

    /**
     * @param list<string>|null $vars
     *
     * @return list<mixed>
     */
    private function assignment(AssignStmt $statement, Scope $scope, int $line, ?array $vars): array
    {
        $value = $this->expr($statement->value, $scope);
        $target = $statement->target;
        if ($target instanceof Name) {
            if (!$scope->has($target->name)) {
                $this->finding($target, isset($this->constants[$target->name])
                    ? \sprintf('"%s" is a constant of the file: it does not change. Keep what changes in a variable (let name = %s)', $target->name, $target->name)
                    : \sprintf('"%s" is not declared: use "let %s = …" first', $target->name, $target->name));
            }

            return ['set', $line, $vars, $target->name, $value];
        }
        // a.b[c] = v: the root variable takes a copy with the member set.
        $path = [];
        while ($target instanceof Member || $target instanceof Index) {
            array_unshift($path, $target instanceof Member ? [false, $target->name] : [true, $this->expr($target->key, $scope)]);
            $target = $target->object;
        }
        if (!$target instanceof Name || !$scope->has($target->name)) {
            $this->finding($statement->target, $target instanceof Name && isset($this->constants[$target->name])
                ? \sprintf('"%s" is a constant of the file: it does not change. Take a copy to change (let name = %s)', $target->name, $target->name)
                : 'Only a variable, or a member or index of one, can be assigned to');

            return ['nothing', $line, $vars];
        }

        return ['assign', $line, $vars, $target->name, $path, $value];
    }

    /**
     * An expression's operations: the operation's name first, then what it takes.
     *
     * @return list<mixed>
     */
    private function expr(Expr $expr, Scope $scope): array
    {
        if ($expr instanceof Literal) {
            return ['value', $expr->value];
        }
        if ($expr instanceof Str) {
            return ['value', $expr->value];
        }
        if ($expr instanceof ListLit) {
            return ['list', array_map(fn(Expr $item): array => $this->expr($item, $scope), $expr->items)];
        }
        if ($expr instanceof MapLit) {
            if ($expr->pairs === []) {
                // An empty map is not an empty list: JSON writes it {} (Ops::emptyMap).
                return ['empty_map'];
            }
            $pairs = [];
            $written = [];
            foreach ($expr->pairs as [$key, $value]) {
                if ($key instanceof Str) {
                    if (isset($written[$key->value])) {
                        $this->finding($key, \sprintf('"%s" is given twice', $key->value));
                    }
                    $written[$key->value] = true;
                }
                $pairs[] = $key instanceof Str ? [false, $key->value, $this->expr($value, $scope)] : [true, $this->expr($key, $scope), $this->expr($value, $scope)];
            }

            // PHP would take a map that begins at 0 for a list: such a one, and one whose first key is worked
            // out, is kept as the map it is (Ops::mapOf).
            $first = $expr->pairs[0][0];

            return ['map', $pairs, !($first instanceof Str && $first->value !== '0')];
        }
        if ($expr instanceof Name) {
            if ($scope->has($expr->name)) {
                return ['var', $expr->name];
            }
            if (isset($this->constants[$expr->name])) {
                $this->grows(self::size($this->constants[$expr->name]), $expr);

                return $this->constants[$expr->name];
            }
            $this->finding($expr, $this->catalog->knows($expr->name)
                ? \sprintf('"%s" is a namespace: call one of its functions', $expr->name)
                : self::unknown($expr->name));

            return ['nil'];
        }
        if ($expr instanceof Member) {
            $root = $this->root($expr);
            if ($root !== null && !$scope->has($root->name) && !isset($this->constants[$root->name])) {
                $this->finding($expr, $this->catalog->knows($root->name)
                    ? \sprintf('"%s" is a function or a namespace: call it', $this->dotted($expr))
                    : self::unknown($root->name));

                return ['nil'];
            }

            return ['get', $this->expr($expr->object, $scope), ['value', $expr->name]];
        }
        if ($expr instanceof Index) {
            return ['get', $this->expr($expr->object, $scope), $this->expr($expr->key, $scope)];
        }
        if ($expr instanceof Call) {
            return $this->call($expr, $scope);
        }
        if ($expr instanceof Filter) {
            if (!\in_array($expr->name, Ops::FILTERS, true)) {
                $this->finding($expr, \sprintf('Unknown filter "%s"', $expr->name));
            } else {
                $this->arity($expr, 'filter', $expr->name, \count($expr->args), Ops::FILTER_ARGUMENTS[$expr->name]);
            }

            return ['filter', $expr->name, $this->expr($expr->value, $scope), $this->args($expr->args, $scope)];
        }
        if ($expr instanceof Test) {
            if (!\in_array($expr->name, Ops::TESTS, true)) {
                $this->finding($expr, \sprintf('Unknown test "%s"', $expr->name));
            } else {
                $this->arity($expr, 'test', $expr->name, \count($expr->args), Ops::TEST_ARGUMENTS[$expr->name] ?? [0, 0]);
            }

            return ['test', $expr->name, $expr->negated, $this->expr($expr->value, $scope), $this->args($expr->args, $scope)];
        }
        if ($expr instanceof Unary) {
            $operand = $this->expr($expr->operand, $scope);

            return [match ($expr->op) {
                'not' => 'not',
                '-' => 'negative',
                default => 'positive',
            }, $operand];
        }
        if ($expr instanceof Binary) {
            return $this->binary($expr, $scope);
        }
        if ($expr instanceof Ternary) {
            if ($expr->then === $expr->test) {
                return ['either', $this->expr($expr->test, $scope), $this->expr($expr->else, $scope)];
            }

            return ['choose', $this->expr($expr->test, $scope), $this->expr($expr->then, $scope), $this->expr($expr->else, $scope)];
        }
        if ($expr instanceof FnExpr) {
            return $this->lambda($expr, $scope);
        }
        if ($expr instanceof FailExpr) {
            return ['fail', $this->expr($expr->error, $scope)];
        }
        if ($expr instanceof Spec) {
            $this->finding($expr, \sprintf('Unknown name "%s"', $expr->name));

            return ['nil'];
        }

        throw new \LogicException('Unknown expression ' . $expr::class);
    }

    /** @return list<mixed> */
    private function binary(Binary $expr, Scope $scope): array
    {
        if (!\in_array($expr->op, Engine::OPERATORS, true)) {
            throw new \LogicException('Unknown operator ' . $expr->op);
        }

        return ['binary', $expr->op, $this->expr($expr->left, $scope), $this->expr($expr->right, $scope)];
    }

    /** @return list<mixed> */
    private function call(Call $expr, Scope $scope): array
    {
        $callee = $expr->callee;
        $args = $this->args($expr->args, $scope);
        if ($callee instanceof Name) {
            if ($scope->has($callee->name)) {
                return ['invoke', ['var', $callee->name], $args];
            }
            if (isset($this->topFunctions[$callee->name])) {
                [$least, $most] = $this->topParams[$callee->name];
                if (\count($expr->args) < $least || \count($expr->args) > $most) {
                    $this->finding($expr, $least === $most
                        ? \sprintf('"%s" takes %d argument%s, not %d', $callee->name, $most, $most === 1 ? '' : 's', \count($expr->args))
                        : \sprintf('"%s" takes %d to %d arguments, not %d', $callee->name, $least, $most, \count($expr->args)));
                }

                return ['function', $this->topFunctions[$callee->name], $args];
            }

            return $this->hostCall($callee->name, $expr, $args);
        }
        if ($callee instanceof Member) {
            $root = $this->root($callee);
            if ($root !== null && !$scope->has($root->name) && !isset($this->constants[$root->name])) {
                if (!$this->named($callee)) {
                    // name[1].f(): no function of the shop is reached through a place in a value.
                    $this->finding($expr, $this->catalog->knows($root->name) ? \sprintf('"%s" is a namespace: its functions are called by name, as %s.name(…)', $root->name, $root->name) : self::unknown($root->name));

                    return ['nil'];
                }

                return $this->hostCall($this->dotted($callee), $expr, $args);
            }
            $this->finding($expr, $root !== null && $this->catalog->knows($root->name)
                ? \sprintf('"%s" is a variable here, which hides the namespace of that name: rename the variable to call %s', $root->name, $this->dotted($callee))
                : 'Values have no methods: use a filter (value|upper) or a function of the host; a function kept in a map is called as map["name"](…)');

            return ['nil'];
        }

        return ['invoke', $this->expr($callee, $scope), $args];
    }

    /**
     * @param list<list<mixed>> $args
     *
     * @return list<mixed>
     */
    private function hostCall(string $name, Call $expr, array $args): array
    {
        $resolved = $this->catalog->resolve($name);
        if ($resolved === null) {
            $root = explode('.', $name)[0];
            $this->finding($expr, $this->catalog->knows($root) ? \sprintf('Unknown function "%s"', $name) : \sprintf('Unknown name "%s"', $root));

            return ['nil'];
        }
        [$function] = $resolved;
        $count = \count($expr->args);
        if ($count < $function->leastArguments || ($function->mostArguments !== null && $count > $function->mostArguments)) {
            $this->finding($expr, $function->mostArguments === $function->leastArguments
                ? \sprintf('"%s" takes %d argument%s, not %d', $name, $function->leastArguments, $function->leastArguments === 1 ? '' : 's', $count)
                : \sprintf('"%s" takes %d to %s arguments, not %d', $name, $function->leastArguments, $function->mostArguments ?? 'any number of', $count));
        }
        // In a test's own body, what makes the test's customers, products and orders asks nothing: it is undone.
        if ($function->needs !== null && !\in_array($function->needs, $this->needs, true) && !($this->inTest && $function->madeInTests !== null)) {
            $this->finding($expr, $function->needs === HostFunction::TESTS
                ? \sprintf('"%s" works in the body of a test alone', $name)
                : \sprintf('"%s" needs the permission "%s": declare it in the extension\'s needs', $name, $function->needs));
        }
        if (isset(self::WORDS[$name])) {
            $this->word($name, $expr);
        }

        return ['host', $name, $args];
    }

    /** Keeps the words a translating call marks; words not written as a string are a finding. */
    private function word(string $name, Call $expr): void
    {
        $words = [];
        foreach (self::WORDS[$name] as $part => $index) {
            if ($index === null) {
                $words[$part] = null;
                continue;
            }
            $arg = $expr->args[$index] ?? null;
            if (!$arg instanceof Str) {
                if ($arg !== null) {
                    $this->finding($arg, \sprintf('"%s" takes the words themselves, written as a string, so they can be listed for translators: put the values in after, as __("%%s left")|replace({"%%s": count})', $name));
                }

                return;
            }
            $words[$part] = $arg->value;
        }
        if ($words[0] !== '') {
            $this->words[] = ['text' => $words[0], 'plural' => $words[1], 'context' => $words[2] ?? '', 'line' => $expr->line];
        }
    }

    /**
     * A function written as a value. It sees the variables around it as they are when it runs, and changes them
     * (it shares them): `let total = 0`, then `items|map(fn(i) { total = total + i })` adds up.
     *
     * @return list<mixed>
     */
    private function lambda(FnExpr $fn, Scope $outer): array
    {
        $scope = new Scope([...$outer->declared(), ...$fn->params]);
        $body = $this->body($fn->body, $scope);
        $captured = array_values(array_diff($outer->declared(), $fn->params));
        $this->grows(array_sum(array_map(strlen(...), $captured)) + 4 * \count($captured), $fn);

        return ['fn', [
            'label' => 'fn',
            'line' => $fn->line,
            'params' => $this->params($fn),
            'locals' => array_values(array_diff($scope->all(), $outer->declared(), $fn->params)),
            'captured' => $captured,
            'body' => $body,
        ]];
    }

    /**
     * @param list<Expr> $args
     *
     * @return list<list<mixed>>
     */
    private function args(array $args, Scope $scope): array
    {
        return array_map(fn(Expr $arg): array => $this->expr($arg, $scope), $args);
    }

    /** The Name a member chain starts from; null when it starts from a call or a literal. */
    private function root(Expr $expr): ?Name
    {
        while ($expr instanceof Member || $expr instanceof Index) {
            $expr = $expr->object;
        }

        return $expr instanceof Name ? $expr : null;
    }

    /** Whether a chain is names and dots only, as a function of the shop is written: shop.orders.find. */
    private function named(Expr $expr): bool
    {
        while ($expr instanceof Member) {
            $expr = $expr->object;
        }

        return $expr instanceof Name;
    }

    /**
     * Counts what is written again and again from one place in the source (a constant where it is used, the
     * variables a function made as a value takes with it, a debug build's variables at each line): a short file
     * can ask for more of it than the server can hold, kept and loaded.
     */
    private function grows(int $bytes, Node $at): void
    {
        $before = $this->grown;
        $this->grown += $bytes;
        if ($before <= self::MOST_GROWN && $this->grown > self::MOST_GROWN) {
            $this->finding($at, 'The script compiles to too much code: a large constant used in many places, or very many functions made as values among very many variables. Keep large data in a function that returns it, and split long functions');
        }
        if ($this->grown > 4 * self::MOST_GROWN) {
            throw new \OverflowException('The script compiles to too much code');
        }
    }

    /** About how much room an expression's operations take kept: their strings and a few bytes for each part. */
    private static function size(mixed $operations): int
    {
        if (\is_array($operations)) {
            $size = 4;
            foreach ($operations as $part) {
                $size += self::size($part);
            }

            return $size;
        }

        return \is_string($operations) ? \strlen($operations) + 2 : 8;
    }

    private function dotted(Expr $expr): string
    {
        $parts = [];
        while ($expr instanceof Member) {
            array_unshift($parts, $expr->name);
            $expr = $expr->object;
        }
        if ($expr instanceof Name) {
            array_unshift($parts, $expr->name);
        }

        return implode('.', $parts);
    }

    /** What to say of a name nothing declares: other languages' words for true, false and null are named. */
    private static function unknown(string $name): string
    {
        $meant = ['True' => 'true', 'TRUE' => 'true', 'False' => 'false', 'FALSE' => 'false', 'None' => 'null', 'nil' => 'null', 'NULL' => 'null', 'Null' => 'null', 'undefined' => 'null'][$name] ?? null;

        return $meant === null ? \sprintf('Unknown name "%s"', $name) : \sprintf('Unknown name "%s": write %s', $name, $meant);
    }

    private function finding(Node $node, string $message): void
    {
        $this->findings[] = new Finding($node->line, $node->column, $message);
    }
}
