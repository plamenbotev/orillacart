<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application;

use OrillaCart\Scripting\Application\Dto\Compiled;
use OrillaCart\Scripting\Application\Dto\Finding;
use OrillaCart\Scripting\Domain\Ast\AssertStmt;
use OrillaCart\Scripting\Domain\Ast\AssignStmt;
use OrillaCart\Scripting\Domain\Ast\Binary;
use OrillaCart\Scripting\Domain\Ast\BreakStmt;
use OrillaCart\Scripting\Domain\Ast\Call;
use OrillaCart\Scripting\Domain\Ast\ContinueStmt;
use OrillaCart\Scripting\Domain\Ast\Declaration;
use OrillaCart\Scripting\Domain\Ast\Expr;
use OrillaCart\Scripting\Domain\Ast\ExprStmt;
use OrillaCart\Scripting\Domain\Ast\FailExpr;
use OrillaCart\Scripting\Domain\Ast\FailStmt;
use OrillaCart\Scripting\Domain\Ast\Filter;
use OrillaCart\Scripting\Domain\Ast\FnExpr;
use OrillaCart\Scripting\Domain\Ast\ForStmt;
use OrillaCart\Scripting\Domain\Ast\IfStmt;
use OrillaCart\Scripting\Domain\Ast\Index;
use OrillaCart\Scripting\Domain\Ast\LetStmt;
use OrillaCart\Scripting\Domain\Ast\ListLit;
use OrillaCart\Scripting\Domain\Ast\Literal;
use OrillaCart\Scripting\Domain\Ast\MapLit;
use OrillaCart\Scripting\Domain\Ast\Member;
use OrillaCart\Scripting\Domain\Ast\Name;
use OrillaCart\Scripting\Domain\Ast\Node;
use OrillaCart\Scripting\Domain\Ast\Program;
use OrillaCart\Scripting\Domain\Ast\ReturnStmt;
use OrillaCart\Scripting\Domain\Ast\Spec;
use OrillaCart\Scripting\Domain\Ast\Stmt;
use OrillaCart\Scripting\Domain\Ast\Str;
use OrillaCart\Scripting\Domain\Ast\Ternary;
use OrillaCart\Scripting\Domain\Ast\Test;
use OrillaCart\Scripting\Domain\Ast\TryStmt;
use OrillaCart\Scripting\Domain\Ast\Unary;
use OrillaCart\Scripting\Domain\Ast\WhileStmt;
use OrillaCart\Scripting\Domain\Ops;

/**
 * Turns a parsed package into the PHP source of one class (CompiledScript): the declarations as data in its
 * manifest, each function a method. The generated code names nothing of PHP's but the runtime's helpers (Ops,
 * the Context): every operator is an Ops call, every host function goes through the context, every loop and
 * call counts a step. The static check runs as it compiles: unknown names and functions, wrong arities, filters
 * and tests that do not exist, permissions the extension did not declare, are findings, and no source is made.
 */
final class Compiler
{
    public const string NAMESPACE = 'OrillaCart\\Generated\\Scripts';
    private const string OPS = '\\' . Ops::class;
    private const string CATCHABLE = '\\OrillaCart\\Scripting\\Domain\\Catchable';

    /** @var list<Finding> */
    private array $findings = [];
    /** @var list<string> the methods' source */
    private array $methods = [];
    private int $methodCount = 0;
    private int $tempCount = 0;
    /** @var array<string, string> top-level function name → method */
    private array $topFunctions = [];
    /** @var array<string, array{int, int}> top-level function name → how many arguments it takes, at least and at most */
    private array $topParams = [];
    /** @var array<string, string> a constant's name (`let NAME = …` at the top level) → the PHP of its value */
    private array $constants = [];
    /** @var list<string> the permissions the package declares */
    private array $needs = [];
    /** The bytes of code written more than once from one place in the source: see grows(). */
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
     * @param string $classSuffix what tells this class from every other: the package's id and checksum
     * @param bool   $debug       the debug build: each statement reports its variables to a recording (design 71)
     */
    public function compile(Program $program, string $classSuffix, string $namespace, bool $debug = false): Compiled
    {
        $this->debug = $debug;
        $this->findings = [];
        $this->methods = [];
        $this->methodCount = 0;
        $this->tempCount = 0;
        $this->topFunctions = [];
        $this->topParams = [];
        $this->constants = [];
        $this->needs = [];
        $this->inTest = false;
        $this->words = [];
        $className = 'Script_' . preg_replace('/[^A-Za-z0-9_]/', '_', $classSuffix);

        $extension = null;
        $lowered = [];
        $this->grown = 0;
        foreach ($program->declarations as $declaration) {
            if ($declaration->kind === 'fn' && $declaration->name !== null) {
                if (isset($this->topFunctions[$declaration->name])) {
                    $this->finding($declaration, \sprintf('The function "%s" is declared twice', $declaration->name));
                } elseif (isset($lowered[strtolower($declaration->name)])) {
                    // PHP, which runs the compiled functions, tells names apart by their letters only.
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
                $this->needs = $this->declaredNeeds($declaration);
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
            return new Compiled($namespace . '\\' . $className, null, $this->findings, $this->words);
        }

        $source = "<?php\n\ndeclare(strict_types=1);\n\nnamespace " . $namespace . ";\n\n"
            . "/** Generated from a script package: do not edit. */\n"
            . "final class {$className} extends \\" . CompiledScript::class . "\n{\n"
            . "    public static function manifest(): array\n    {\n        return " . $this->indent($this->phpArray($manifest), 2) . ";\n    }\n"
            . ($this->methods === [] ? '' : "\n" . implode("\n", $this->methods))
            . "}\n";

        return new Compiled($namespace . '\\' . $className, $source, [], $this->words);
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
     * customers:read, customers:write, http.
     *
     * @return list<string>
     */
    private function declaredNeeds(Declaration $declaration): array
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
            if ($key->value === 'http' || $key->value === 'templates') {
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
            $this->constants[$name] = 'null';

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
     * A function's parameters as PHP: one with a default takes it when the caller leaves it out.
     */
    private function params(FnExpr $fn): string
    {
        $params = [];
        foreach ($fn->params as $param) {
            $default = $fn->defaults[$param] ?? null;
            if ($default === null) {
                $params[] = '$v_' . $param;
                continue;
            }
            if (!$default instanceof Str && !$default instanceof Literal) {
                $this->finding($default, \sprintf('The default of "%s" is a value written out: a number (not below zero), a string, true, false or null; work anything else out in the function (%s = %s ?? …)', $param, $param, $param));
                $params[] = '$v_' . $param . ' = null';
                continue;
            }
            $params[] = '$v_' . $param . ' = ' . self::literal($default->value);
        }

        return implode(', ', $params);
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
        if ($name !== null && preg_match('#^[A-Za-z0-9_./{}:-]+$#', $name) !== 1) {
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
            if ($text !== null && preg_match('/^-?\d+(\.\d+)?$/', $text) === 1) {
                return [self::MONEY => $text];
            }
            $this->finding($expr, 'money() in a declaration takes an amount written out: money("9.00")');

            return null;
        }
        $this->finding($expr, 'Declarations take values, not code');

        return null;
    }

    /**
     * Compiles a function to a method of the class; returns the method's name. Every function tells the context
     * where it starts and ends (design 71), so an error says where it happened and what called it.
     *
     * @param string $label the function as the script names it: `price_for`, `on order_paid`, `cart_rule x: check`
     */
    private function method(?string $name, FnExpr $fn, string $label): string
    {
        $name ??= 'm_' . ++$this->methodCount;
        $scope = new Scope($fn->params);
        $body = $this->body($fn->body, $scope, 3);
        $params = $this->params($fn);
        $declared = array_diff($scope->all(), $fn->params);
        $init = $declared === [] ? '' : '            $v_' . implode(' = $v_', $declared) . " = null;\n";
        $this->methods[] = "    public function {$name}({$params})\n    {\n        \$this->c->step();\n        \$this->c->enter(" . self::literal($label) . ", {$fn->line});\n        try {\n{$init}{$body}            return \$this->c->result(null);\n        } finally {\n            \$this->c->leave();\n        }\n    }\n";

        return $name;
    }

    /**
     * @param list<Stmt> $statements
     */
    private function body(array $statements, Scope $scope, int $depth): string
    {
        $code = '';
        foreach ($statements as $statement) {
            $code .= $this->statement($statement, $scope, $depth);
        }

        return $code;
    }

    /**
     * The statements of a block (a branch, a loop's body, a try or its catch): what they declare is theirs.
     *
     * Each time the block runs its variables are new ones: they are unset first, which parts them from any closure
     * an earlier pass made (closures capture by reference), so a closure made in one pass of a loop keeps that
     * pass's values. `$values` are what the block's `$variables` start as, set after that.
     *
     * @param list<Stmt>             $statements
     * @param list<string>           $variables  what the block declares before its statements: a loop's, a catch's
     * @param array<string, string>  $values     the PHP each of `$variables` starts as
     */
    private function block(array $statements, Scope $scope, int $depth, array $variables = [], ?Node $at = null, array $values = []): string
    {
        $scope->enterBlock();
        try {
            foreach ($variables as $variable) {
                if ($scope->has($variable) && $at !== null) {
                    $this->finding($at, \sprintf('"%s" is already declared here: name the loop\'s or the catch\'s variable differently', $variable));
                }
                $scope->declare($variable);
            }
            $body = $this->body($statements, $scope, $depth);
            $pad = str_repeat('    ', $depth);
            $names = $scope->blockNames();
            $fresh = $names === [] ? '' : $pad . 'unset($v_' . implode(', $v_', $names) . ");\n";
            foreach ($values as $variable => $value) {
                $fresh .= "{$pad}\$v_{$variable} = {$value};\n";
            }

            return $fresh . $body;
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

    private function statement(Stmt $statement, Scope $scope, int $depth): string
    {
        $pad = str_repeat('    ', $depth);

        $variables = $this->debug ? ', ' . $this->variables($scope) : '';
        $this->grows(\strlen($variables), $statement);

        return $pad . '$this->c->at(' . $statement->line . $variables . ");\n" . $this->code($statement, $scope, $depth, $pad);
    }

    /** The variables in scope as a map of their names, for the debug build. */
    private function variables(Scope $scope): string
    {
        $pairs = array_map(static fn(string $name): string => self::literal($name) . ' => $v_' . $name, $scope->declared());

        return '[' . implode(', ', $pairs) . ']';
    }

    private function code(Stmt $statement, Scope $scope, int $depth, string $pad): string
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
            return "{$pad}unset(\$v_{$statement->name});\n{$pad}\$v_{$statement->name} = {$value};\n";
        }
        if ($statement instanceof AssignStmt) {
            return $pad . $this->assignment($statement, $scope) . "\n";
        }
        if ($statement instanceof IfStmt) {
            $code = '';
            foreach ($statement->branches as $index => [$test, $body]) {
                // An elif's test is on its own line, which an error in it names.
                $keyword = $index === 0 ? 'if (' : "} elseif (\$this->c->on({$test->line}) && ";
                $code .= "{$pad}{$keyword}" . self::OPS . '::truthy(' . $this->expr($test, $scope) . ")) {\n" . $this->block($body, $scope, $depth + 1);
            }
            if ($statement->else !== null) {
                $code .= "{$pad}} else {\n" . $this->block($statement->else, $scope, $depth + 1);
            }

            return $code . "{$pad}}\n";
        }
        if ($statement instanceof ForStmt) {
            $iterable = $this->expr($statement->iterable, $scope);
            // Into temporaries, then the pass's own variables: foreach would write through a captured reference.
            if ($statement->key !== null && $statement->key === $statement->value) {
                $this->finding($statement, \sprintf('The key and the value are both named "%s": name one of them differently', $statement->key));
            }
            $value = '$t_' . ++$this->tempCount;
            $values = [$statement->value => $value];
            $as = $value;
            if ($statement->key !== null) {
                $key = '$t_' . ++$this->tempCount;
                $values = [$statement->key => $key] + $values;
                $as = $key . ' => ' . $value;
            }
            $scope->enterLoop();
            $body = $this->block($statement->body, $scope, $depth + 1, array_keys($values), $statement, $values);
            $scope->leaveLoop();

            return "{$pad}foreach (" . self::OPS . "::iterable({$iterable}) as {$as}) {\n{$pad}    \$this->c->step();\n{$body}{$pad}}\n";
        }
        if ($statement instanceof WhileStmt) {
            $test = $this->expr($statement->test, $scope);
            $scope->enterLoop();
            $body = $this->block($statement->body, $scope, $depth + 1);
            $scope->leaveLoop();

            // The test runs again after each pass: an error in it is at its line, not at the body's last.
            return "{$pad}while (\$this->c->on({$statement->line}) && " . self::OPS . "::truthy({$test})) {\n{$pad}    \$this->c->step();\n{$body}{$pad}}\n";
        }
        if ($statement instanceof ReturnStmt) {
            return $pad . 'return $this->c->result(' . ($statement->value === null ? 'null' : $this->expr($statement->value, $scope)) . ");\n";
        }
        if ($statement instanceof BreakStmt || $statement instanceof ContinueStmt) {
            $word = $statement instanceof BreakStmt ? 'break' : 'continue';
            if (!$scope->inLoop()) {
                $this->finding($statement, \sprintf('"%s" belongs in a loop', $word));
            }

            return "{$pad}{$word};\n";
        }
        if ($statement instanceof TryStmt) {
            $body = $this->block($statement->body, $scope, $depth + 1);
            $caught = '$e_' . ++$this->tempCount;
            $variables = $statement->variable === null ? [] : [$statement->variable => "{$caught}->value()"];
            $handler = $this->block($statement->handler, $scope, $depth + 1, array_keys($variables), $statement, $variables);

            return "{$pad}try {\n{$body}{$pad}} catch (" . self::CATCHABLE . " {$caught}) {\n{$handler}{$pad}}\n";
        }
        if ($statement instanceof FailStmt) {
            return "{$pad}throw " . self::OPS . '::failure(' . $this->expr($statement->error, $scope) . ");\n";
        }
        if ($statement instanceof AssertStmt) {
            $message = $statement->message === null ? 'null' : $this->expr($statement->message, $scope);

            return $pad . self::OPS . '::assert(' . $this->expr($statement->test, $scope) . ", {$message}, {$statement->line});\n";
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

            return $pad . $this->expr($expr, $scope) . ";\n";
        }

        throw new \LogicException('Unknown statement ' . $statement::class);
    }

    private function assignment(AssignStmt $statement, Scope $scope): string
    {
        $value = $this->expr($statement->value, $scope);
        $target = $statement->target;
        if ($target instanceof Name) {
            if (!$scope->has($target->name)) {
                $this->finding($target, isset($this->constants[$target->name])
                    ? \sprintf('"%s" is a constant of the file: it does not change. Keep what changes in a variable (let name = %s)', $target->name, $target->name)
                    : \sprintf('"%s" is not declared: use "let %s = …" first', $target->name, $target->name));
            }

            return "\$v_{$target->name} = {$value};";
        }
        // a.b[c] = v: the root variable takes a copy with the member set.
        $path = [];
        while ($target instanceof Member || $target instanceof Index) {
            array_unshift($path, $target instanceof Member ? self::literal($target->name) : self::OPS . '::key(' . $this->expr($target->key, $scope) . ')');
            $target = $target->object;
        }
        if (!$target instanceof Name || !$scope->has($target->name)) {
            $this->finding($statement->target, $target instanceof Name && isset($this->constants[$target->name])
                ? \sprintf('"%s" is a constant of the file: it does not change. Take a copy to change (let name = %s)', $target->name, $target->name)
                : 'Only a variable, or a member or index of one, can be assigned to');

            return '';
        }

        return "\$v_{$target->name} = " . self::OPS . "::assign(\$v_{$target->name}, [" . implode(', ', $path) . "], {$value});";
    }

    private function expr(Expr $expr, Scope $scope): string
    {
        if ($expr instanceof Literal) {
            return self::literal($expr->value);
        }
        if ($expr instanceof Str) {
            return self::literal($expr->value);
        }
        if ($expr instanceof ListLit) {
            return '[' . implode(', ', array_map(fn(Expr $item): string => $this->expr($item, $scope), $expr->items)) . ']';
        }
        if ($expr instanceof MapLit) {
            if ($expr->pairs === []) {
                // An empty map is not an empty list: JSON writes it {} (Ops::emptyMap).
                return self::OPS . '::emptyMap()';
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
                $pairs[] = ($key instanceof Str ? self::literal($key->value) : self::OPS . '::key(' . $this->expr($key, $scope) . ')') . ' => ' . $this->expr($value, $scope);
            }

            // PHP would take a map that begins at 0 for a list: such a one, and one whose first key is worked
            // out, is kept as the map it is (Ops::mapOf).
            $first = $expr->pairs[0][0];
            $array = '[' . implode(', ', $pairs) . ']';

            return $first instanceof Str && $first->value !== '0' ? $array : self::OPS . '::mapOf(' . $array . ')';
        }
        if ($expr instanceof Name) {
            if ($scope->has($expr->name)) {
                return '$v_' . $expr->name;
            }
            if (isset($this->constants[$expr->name])) {
                $this->grows(\strlen($this->constants[$expr->name]), $expr);

                return $this->constants[$expr->name];
            }
            $this->finding($expr, $this->catalog->knows($expr->name)
                ? \sprintf('"%s" is a namespace: call one of its functions', $expr->name)
                : self::unknown($expr->name));

            return 'null';
        }
        if ($expr instanceof Member) {
            $root = $this->root($expr);
            if ($root !== null && !$scope->has($root->name) && !isset($this->constants[$root->name])) {
                $this->finding($expr, $this->catalog->knows($root->name)
                    ? \sprintf('"%s" is a function or a namespace: call it', $this->dotted($expr))
                    : self::unknown($root->name));

                return 'null';
            }

            return self::OPS . '::get(' . $this->expr($expr->object, $scope) . ', ' . self::literal($expr->name) . ')';
        }
        if ($expr instanceof Index) {
            return self::OPS . '::get(' . $this->expr($expr->object, $scope) . ', ' . $this->expr($expr->key, $scope) . ')';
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

            return '$this->c->bytes(' . self::OPS . '::filter(' . self::literal($expr->name) . ', ' . $this->expr($expr->value, $scope) . ', ' . $this->args($expr->args, $scope) . ', $this->c->room()))';
        }
        if ($expr instanceof Test) {
            if (!\in_array($expr->name, Ops::TESTS, true)) {
                $this->finding($expr, \sprintf('Unknown test "%s"', $expr->name));
            } else {
                $this->arity($expr, 'test', $expr->name, \count($expr->args), Ops::TEST_ARGUMENTS[$expr->name] ?? [0, 0]);
            }

            return ($expr->negated ? '!' : '') . self::OPS . '::test(' . self::literal($expr->name) . ', ' . $this->expr($expr->value, $scope) . ', ' . $this->args($expr->args, $scope) . ')';
        }
        if ($expr instanceof Unary) {
            $operand = $this->expr($expr->operand, $scope);

            return match ($expr->op) {
                'not' => '!' . self::OPS . "::truthy({$operand})",
                '-' => self::OPS . "::neg({$operand})",
                default => self::OPS . "::add(0, {$operand})",
            };
        }
        if ($expr instanceof Binary) {
            return $this->binary($expr, $scope);
        }
        if ($expr instanceof Ternary) {
            if ($expr->then === $expr->test) {
                $temp = '$t_' . ++$this->tempCount;

                return '(' . self::OPS . "::truthy({$temp} = " . $this->expr($expr->test, $scope) . ") ? {$temp} : " . $this->expr($expr->else, $scope) . ')';
            }

            return '(' . self::OPS . '::truthy(' . $this->expr($expr->test, $scope) . ') ? ' . $this->expr($expr->then, $scope) . ' : ' . $this->expr($expr->else, $scope) . ')';
        }
        if ($expr instanceof FnExpr) {
            return $this->lambda($expr, $scope);
        }
        if ($expr instanceof FailExpr) {
            return '(throw ' . self::OPS . '::failure(' . $this->expr($expr->error, $scope) . '))';
        }
        if ($expr instanceof Spec) {
            $this->finding($expr, \sprintf('Unknown name "%s"', $expr->name));

            return 'null';
        }

        throw new \LogicException('Unknown expression ' . $expr::class);
    }

    private function binary(Binary $expr, Scope $scope): string
    {
        $left = $this->expr($expr->left, $scope);
        $right = $this->expr($expr->right, $scope);
        $ops = self::OPS;

        return match ($expr->op) {
            'or' => "({$ops}::truthy({$left}) || {$ops}::truthy({$right}))",
            'and' => "({$ops}::truthy({$left}) && {$ops}::truthy({$right}))",
            '==' => "{$ops}::eq({$left}, {$right})",
            '!=' => "!{$ops}::eq({$left}, {$right})",
            '<' => "({$ops}::cmp({$left}, {$right}) < 0)",
            '>' => "({$ops}::cmp({$left}, {$right}) > 0)",
            '<=' => "({$ops}::cmp({$left}, {$right}) <= 0)",
            '>=' => "({$ops}::cmp({$left}, {$right}) >= 0)",
            'in' => "{$ops}::in({$left}, {$right})",
            'not in' => "!{$ops}::in({$left}, {$right})",
            'starts with' => "{$ops}::startsWith({$left}, {$right})",
            'ends with' => "{$ops}::endsWith({$left}, {$right})",
            'matches' => "{$ops}::matches({$left}, {$right})",
            '..' => "\$this->c->bytes({$ops}::range({$left}, {$right}))",
            '+' => "{$ops}::add({$left}, {$right})",
            '-' => "{$ops}::sub({$left}, {$right})",
            '~' => "\$this->c->bytes({$ops}::concat({$left}, {$right}))",
            '*' => "{$ops}::mul({$left}, {$right})",
            '/' => "{$ops}::div({$left}, {$right})",
            '//' => "{$ops}::intdiv({$left}, {$right})",
            '%' => "{$ops}::mod({$left}, {$right})",
            '**' => "{$ops}::pow({$left}, {$right})",
            '??' => "(({$left}) ?? ({$right}))",
            default => throw new \LogicException('Unknown operator ' . $expr->op),
        };
    }

    private function call(Call $expr, Scope $scope): string
    {
        $callee = $expr->callee;
        $args = $this->args($expr->args, $scope);
        if ($callee instanceof Name) {
            if ($scope->has($callee->name)) {
                return self::OPS . "::invoke(\$v_{$callee->name}, {$args})";
            }
            if (isset($this->topFunctions[$callee->name])) {
                [$least, $most] = $this->topParams[$callee->name];
                if (\count($expr->args) < $least || \count($expr->args) > $most) {
                    $this->finding($expr, $least === $most
                        ? \sprintf('"%s" takes %d argument%s, not %d', $callee->name, $most, $most === 1 ? '' : 's', \count($expr->args))
                        : \sprintf('"%s" takes %d to %d arguments, not %d', $callee->name, $least, $most, \count($expr->args)));
                }

                return '$this->' . $this->topFunctions[$callee->name] . '(...' . $args . ')';
            }

            return $this->hostCall($callee->name, $expr, $args);
        }
        if ($callee instanceof Member) {
            $root = $this->root($callee);
            if ($root !== null && !$scope->has($root->name) && !isset($this->constants[$root->name])) {
                if (!$this->named($callee)) {
                    // name[1].f(): no function of the shop is reached through a place in a value.
                    $this->finding($expr, $this->catalog->knows($root->name) ? \sprintf('"%s" is a namespace: its functions are called by name, as %s.name(…)', $root->name, $root->name) : self::unknown($root->name));

                    return 'null';
                }

                return $this->hostCall($this->dotted($callee), $expr, $args);
            }
            $this->finding($expr, $root !== null && $this->catalog->knows($root->name)
                ? \sprintf('"%s" is a variable here, which hides the namespace of that name: rename the variable to call %s', $root->name, $this->dotted($callee))
                : 'Values have no methods: use a filter (value|upper) or a function of the host; a function kept in a map is called as map["name"](…)');

            return 'null';
        }

        return self::OPS . '::invoke(' . $this->expr($callee, $scope) . ", {$args})";
    }

    private function hostCall(string $name, Call $expr, string $args): string
    {
        $resolved = $this->catalog->resolve($name);
        if ($resolved === null) {
            $root = explode('.', $name)[0];
            $this->finding($expr, $this->catalog->knows($root) ? \sprintf('Unknown function "%s"', $name) : \sprintf('Unknown name "%s"', $root));

            return 'null';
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
            $this->finding($expr, \sprintf('"%s" needs the permission "%s": declare it in the extension\'s needs', $name, $function->needs));
        }
        if (isset(self::WORDS[$name])) {
            $this->word($name, $expr);
        }

        return '$this->c->call(' . self::literal($name) . ", {$args})";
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
     * (they are captured by reference): `let total = 0`, then `items|map(fn(i) { total = total + i })` adds up.
     */
    private function lambda(FnExpr $fn, Scope $outer): string
    {
        $scope = new Scope([...$outer->declared(), ...$fn->params]);
        $body = $this->body($fn->body, $scope, 4);
        $params = $this->params($fn);
        $captured = array_values(array_diff($outer->declared(), $fn->params));
        $use = $captured === [] ? '' : ' use (&$v_' . implode(', &$v_', $captured) . ')';
        $this->grows(\strlen($use), $fn);
        $declared = array_diff($scope->all(), $outer->declared(), $fn->params);
        $init = $declared === [] ? '' : '                $v_' . implode(' = $v_', $declared) . " = null;\n";

        return "(function ({$params}){$use} {\n            \$this->c->step();\n            \$this->c->enter('fn', {$fn->line});\n            try {\n{$init}{$body}                return \$this->c->result(null);\n            } finally {\n                \$this->c->leave();\n            }\n        })";
    }

    /**
     * @param list<Expr> $args
     */
    private function args(array $args, Scope $scope): string
    {
        return '[' . implode(', ', array_map(fn(Expr $arg): string => $this->expr($arg, $scope), $args)) . ']';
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
     * Counts code that is written again and again from one place in the source (a constant where it is used,
     * the variables a function made as a value takes with it, a debug build's variables at each line): a short
     * file can ask for more of it than the server can hold.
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

    /** A PHP array literal of plain data. */
    private function phpArray(mixed $value): string
    {
        if (\is_array($value)) {
            $items = [];
            $list = array_is_list($value);
            foreach ($value as $key => $item) {
                $items[] = ($list ? '' : self::literal((string) $key) . ' => ') . $this->phpArray($item);
            }

            return '[' . implode(', ', $items) . ']';
        }

        return self::literal($value);
    }

    /**
     * A PHP literal of a scalar. Strings are single-quoted with only the quote and the backslash escaped, which
     * is every string PHP can read back as it was, NUL and all; var_export would write a NUL as `"\0"`, a
     * double-quoted string the GeneratedCodeGate refuses.
     */
    private static function literal(mixed $value): string
    {
        if (\is_string($value)) {
            return "'" . strtr($value, ['\\' => '\\\\', "'" => "\\'"]) . "'";
        }
        // A number below zero as the code of a function writes it: the gate knows no minus sign.
        if ((\is_int($value) || \is_float($value)) && $value < 0 && $value !== PHP_INT_MIN) {
            return self::OPS . '::neg(' . var_export(-$value, true) . ')';
        }

        return var_export($value, true);
    }

    private function indent(string $code, int $depth): string
    {
        return str_replace("\n", "\n" . str_repeat('    ', $depth), $code);
    }
}
