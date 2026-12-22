<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Domain;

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

/**
 * Reads a script into its syntax tree. Declarations at the top level; statements in function bodies; Twig's
 * expression grammar in both, with the declarations' values read declaratively (a bare word is a spec, not a
 * variable). A statement ends at the end of its line; a line cannot end inside brackets or after an operator.
 */
final class Parser
{
    public const array KEYWORDS = ['let', 'fn', 'if', 'elif', 'else', 'for', 'in', 'while', 'return', 'break', 'continue', 'try', 'catch', 'fail', 'assert', 'true', 'false', 'null', 'and', 'or', 'not', 'is'];

    /**
     * Binary operators by precedence, Twig's: higher binds tighter. `~` is below `+` and `-`, as Twig 4 has it (3.15
     * deprecated the old order): "Total: " ~ a + b adds first.
     */
    private const array BINARY = [
        'or' => 10, 'and' => 15,
        '==' => 20, '!=' => 20, '<' => 20, '>' => 20, '<=' => 20, '>=' => 20, 'in' => 20, 'not in' => 20, 'starts with' => 20, 'ends with' => 20, 'matches' => 20,
        '..' => 25, '~' => 27, '+' => 30, '-' => 30, '*' => 60, '/' => 60, '//' => 60, '%' => 60, '**' => 200, '??' => 300,
    ];
    /** The operators that group from the right: a ?? b ?? c, 2 ** 3 ** 2. */
    private const array RIGHT = ['??', '**'];
    private const int NOT_PRECEDENCE = 50;

    /** @var list<Token> */
    private array $tokens;
    private int $at = 0;
    /** @var array<int, Expr> the expressions written in parentheses, by object id: (not a) == b is meant as written */
    private array $wrapped = [];
    /** How deep the parse is in blocks and expressions; past MAX_DEPTH the source is refused rather than the stack. */
    private int $depth = 0;
    public const int MAX_DEPTH = 200;
    /**
     * How many operations may stand on one another in an expression: `a.b.c`, `a + b + c` and `a|x|y` each put
     * one on the last, with no bracket to count. PHP reads the compiled code, and frees the parsed one, a level
     * at a time; past some thousands it cannot.
     */
    public const int MAX_HEIGHT = 1000;
    /** The height of the expression last parsed, and the tallest of those parsed since it was last set to 0. */
    private int $height = 0;
    private int $peak = 0;

    public function __construct(string $source)
    {
        $this->tokens = Lexer::tokens($source);
    }

    public static function parse(string $source): Program
    {
        return new self($source)->program();
    }

    private function program(): Program
    {
        $declarations = [];
        $this->skipNewlines();
        while (!$this->peek()->is(TokenKind::End)) {
            $declarations[] = $this->declaration();
            $this->endOfLine();
            $this->skipNewlines();
        }

        return new Program($declarations, 1, 1);
    }

    /**
     * `kind word… "name" { props } fn(…) {…}`, or a top-level `fn name(…) {…}`.
     */
    private function declaration(): Declaration
    {
        $start = $this->expect(TokenKind::Word);
        if ($start->value === 'fn') {
            $name = $this->expect(TokenKind::Word)->value;

            return new Declaration('fn', [], $name, [], [], [], $this->fnRest($start), $start->line, $start->column);
        }
        if ($start->value === 'let') {
            // A constant: a value written out once, which every function of the package reads.
            $name = $this->variable();
            $this->expect(TokenKind::Punctuation, '=');
            $this->skipNewlines();

            return new Declaration('let', [], $name, ['value' => $this->expression()], [], [], null, $start->line, $start->column);
        }
        if (\in_array($start->value, self::KEYWORDS, true)) {
            throw new SyntaxError(\sprintf('"%s" cannot start a declaration', $start->value), $start->line, $start->column);
        }
        $words = [];
        while ($this->peek()->is(TokenKind::Word) && $this->peek()->value !== 'fn') {
            $words[] = $this->next()->value;
        }
        $name = $this->peek()->is(TokenKind::Text) ? $this->next()->value : null;
        [$props, $functions, $nested] = $this->peek()->is(TokenKind::Punctuation, '{') ? $this->declarationBlock() : [[], [], []];
        $handler = null;
        if ($this->peek()->is(TokenKind::Word, 'fn')) {
            $handler = $this->fnRest($this->next());
        }

        return new Declaration($start->value, $words, $name, $props, $functions, $nested, $handler, $start->line, $start->column);
    }

    /**
     * @return array{array<string, Expr>, array<string, FnExpr>, list<Declaration>}
     */
    private function declarationBlockHere(): array
    {
        $this->expect(TokenKind::Punctuation, '{');
        $props = [];
        $functions = [];
        $nested = [];
        while (true) {
            $this->skipSeparators();
            if ($this->peek()->is(TokenKind::Punctuation, '}')) {
                $this->next();
                break;
            }
            $token = $this->peek();
            if ($token->is(TokenKind::Word, 'fn') && $this->peekAt(1)->is(TokenKind::Word)) {
                $this->next();
                $name = $this->expect(TokenKind::Word);
                if (isset($functions[$name->value])) {
                    throw new SyntaxError(\sprintf('The function "%s" is declared twice', $name->value), $name->line, $name->column);
                }
                $functions[$name->value] = $this->fnRest($token);
                continue;
            }
            if (($token->is(TokenKind::Word) || $token->is(TokenKind::Text)) && $this->peekAt(1)->is(TokenKind::Punctuation, ':')) {
                $this->next();
                $this->next();
                if (isset($props[$token->value])) {
                    throw new SyntaxError(\sprintf('"%s" is given twice', $token->value), $token->line, $token->column);
                }
                $this->skipNewlines();
                $props[$token->value] = $this->expression(true);
                continue;
            }
            if ($token->is(TokenKind::Word)) {
                $nested[] = $this->declaration();
                continue;
            }
            throw new SyntaxError(\sprintf('Expected a property, a function or a declaration, not %s', $token->describe()), $token->line, $token->column);
        }

        return [$props, $functions, $nested];
    }

    /** After the `fn` word, with or without a name: `(params) { body }`. */
    private function fnRest(Token $fn): FnExpr
    {
        $this->expect(TokenKind::Punctuation, '(');
        $params = [];
        $defaults = [];
        $this->skipNewlines();
        while (!$this->peek()->is(TokenKind::Punctuation, ')')) {
            $param = $this->expect(TokenKind::Word);
            if (\in_array($param->value, self::KEYWORDS, true) || \in_array($param->value, $params, true)) {
                throw new SyntaxError(\sprintf('"%s" cannot be a parameter name', $param->value), $param->line, $param->column);
            }
            $params[] = $param->value;
            // `name = value`: what the parameter is when the caller leaves it out; those come last.
            if ($this->peek()->is(TokenKind::Punctuation, '=')) {
                $this->next();
                $this->skipNewlines();
                $defaults[$param->value] = $this->expression();
            } elseif ($defaults !== []) {
                throw new SyntaxError(\sprintf('"%s" has no default but follows a parameter that has one: those with a default come last', $param->value), $param->line, $param->column);
            }
            $this->skipNewlines();
            if (!$this->peek()->is(TokenKind::Punctuation, ')')) {
                $this->expect(TokenKind::Punctuation, ',');
                $this->skipNewlines();
            }
        }
        $this->next();

        return new FnExpr($params, $this->block(), $fn->line, $fn->column, $defaults);
    }

    /**
     * `{ statements }`
     *
     * @return list<Stmt>
     */
    private function blockHere(): array
    {
        $this->expect(TokenKind::Punctuation, '{');
        $statements = [];
        while (true) {
            $this->skipSeparators();
            if ($this->peek()->is(TokenKind::Punctuation, '}')) {
                $this->next();

                return $statements;
            }
            $statements[] = $this->statement();
            $token = $this->peek();
            if (!$token->is(TokenKind::Newline) && !$token->is(TokenKind::Punctuation, '}') && !$token->is(TokenKind::Punctuation, ';')) {
                throw new SyntaxError(\sprintf('Expected the end of the line after the statement, not %s', $token->describe()), $token->line, $token->column);
            }
        }
    }

    private function statement(): Stmt
    {
        $token = $this->peek();
        if ($token->is(TokenKind::Word)) {
            switch ($token->value) {
                case 'let':
                    $this->next();
                    $name = $this->variable();
                    $this->expect(TokenKind::Punctuation, '=');
                    $this->skipNewlines();

                    return new LetStmt($name, $this->expression(), $token->line, $token->column);
                case 'if':
                    return $this->ifStatement();
                case 'for':
                    $this->next();
                    $first = $this->variable();
                    $key = null;
                    $value = $first;
                    if ($this->peek()->is(TokenKind::Punctuation, ',')) {
                        $this->next();
                        $key = $first;
                        $value = $this->variable();
                    }
                    $this->expect(TokenKind::Word, 'in');
                    $iterable = $this->expression();

                    return new ForStmt($key, $value, $iterable, $this->block(), $token->line, $token->column);
                case 'while':
                    $this->next();
                    $test = $this->expression();

                    return new WhileStmt($test, $this->block(), $token->line, $token->column);
                case 'return':
                    $this->next();
                    $next = $this->peek();
                    $bare = $next->is(TokenKind::Newline) || $next->is(TokenKind::End) || $next->is(TokenKind::Punctuation, '}') || $next->is(TokenKind::Punctuation, ';');

                    return new ReturnStmt($bare ? null : $this->expression(), $token->line, $token->column);
                case 'break':
                    $this->next();

                    return new BreakStmt($token->line, $token->column);
                case 'continue':
                    $this->next();

                    return new ContinueStmt($token->line, $token->column);
                case 'try':
                    $this->next();
                    $body = $this->block();
                    $this->skipNewlines();
                    $this->expect(TokenKind::Word, 'catch');
                    $variable = $this->peek()->is(TokenKind::Word) ? $this->variable() : null;

                    return new TryStmt($body, $variable, $this->block(), $token->line, $token->column);
                case 'fail':
                    $this->next();

                    return new FailStmt($this->expression(), $token->line, $token->column);
                case 'assert':
                    $this->next();
                    $test = $this->expression();
                    $message = null;
                    if ($this->peek()->is(TokenKind::Punctuation, ',')) {
                        $this->next();
                        $this->skipNewlines();
                        $message = $this->expression();
                    }

                    return new AssertStmt($test, $message, $token->line, $token->column);
                case 'fn':
                    throw new SyntaxError($this->peekAt(1)->is(TokenKind::Word)
                        ? 'A function with a name stands at the top level of the file: here, write let name = fn(…) { … }'
                        : '"fn" cannot start a statement here', $token->line, $token->column);
                case 'elif':
                case 'else':
                case 'catch':
                    throw new SyntaxError(\sprintf('"%s" cannot start a statement here', $token->value), $token->line, $token->column);
            }
            // Other languages' words, where they cannot be a variable of the script: followed by a name or a test.
            $after = $this->peekAt(1);
            if (\in_array($token->value, ['var', 'const'], true) && $after->is(TokenKind::Word)) {
                throw new SyntaxError(\sprintf('A variable is declared with "let": let %s = …', $after->value), $token->line, $token->column);
            }
            if (\in_array($token->value, ['function', 'def', 'func'], true) && $after->is(TokenKind::Word)) {
                throw new SyntaxError(\sprintf('A function is written fn %s(…) { … } at the top level of the file, or let %s = fn(…) { … } here', $after->value, $after->value), $token->line, $token->column);
            }
            if (\in_array($token->value, ['elseif', 'elsif'], true) && !$after->is(TokenKind::Punctuation, '=')) {
                throw new SyntaxError(\sprintf('Write "elif", not "%s"', $token->value), $token->line, $token->column);
            }
        }
        $expr = $this->expression();
        if ($this->peek()->is(TokenKind::Punctuation, '=')) {
            if (!$expr instanceof Name && !$expr instanceof Member && !$expr instanceof Index) {
                throw new SyntaxError('Only a variable, or a member or index of one, can be assigned to', $expr->line, $expr->column);
            }
            $this->next();
            $this->skipNewlines();

            return new AssignStmt($expr, $this->expression(), $token->line, $token->column);
        }

        return new ExprStmt($expr, $token->line, $token->column);
    }

    private function ifStatement(): IfStmt
    {
        $start = $this->expect(TokenKind::Word, 'if');
        $branches = [[$this->expression(), $this->block()]];
        $else = null;
        while (true) {
            $mark = $this->at;
            $this->skipNewlines();
            if ($this->peek()->is(TokenKind::Word, 'elif')) {
                $this->next();
                $branches[] = [$this->expression(), $this->block()];
                continue;
            }
            if ($this->peek()->is(TokenKind::Word, 'else')) {
                $this->next();
                if ($this->peek()->is(TokenKind::Word, 'if')) {
                    throw new SyntaxError('Write "elif", not "else if"', $this->peek()->line, $this->peek()->column);
                }
                $else = $this->block();
            } else {
                $this->at = $mark;
            }
            break;
        }

        return new IfStmt($branches, $else, $start->line, $start->column);
    }

    /**
     * @param bool $declarative a bare word is a spec (`text`, `read`, `text { longest: 200 }`), not a variable
     */
    private function expressionHere(bool $declarative, int $precedence): Expr
    {
        $left = $this->unary($declarative);
        if ($declarative) {
            // A declaration's values are data: no operators, no calls.
            return $left;
        }
        $height = $this->height;
        while (true) {
            $op = $this->binaryOperator();
            if ($op === null || self::BINARY[$op] <= $precedence) {
                break;
            }
            $token = $this->peek();
            if ($left instanceof Unary && $left->op === 'not' && self::BINARY[$op] === self::BINARY['=='] && !isset($this->wrapped[spl_object_id($left)])) {
                // `not` binds tighter than a comparison, as in Twig: nobody means (not a) == b, so it is not guessed at.
                throw new SyntaxError(\sprintf('"not" takes only what stands next to it, so this reads (not a) %s b: write %s, or not (a %s b)', $op, match ($op) {
                    '==' => 'a != b',
                    '!=' => 'a == b',
                    'in' => 'a not in b',
                    default => 'the test the other way round',
                }, $op), $token->line, $token->column);
            }
            $this->consumeOperator($op);
            $this->skipNewlines();
            $this->peak = 0;
            $right = $this->expression($declarative, \in_array($op, self::RIGHT, true) ? self::BINARY[$op] - 1 : self::BINARY[$op]);
            $height = $this->taller($height, $token);
            $left = new Binary($op, $left, $right, $token->line, $token->column);
        }
        if ($precedence === 0 && $this->peek()->is(TokenKind::Punctuation, '?')) {
            $token = $this->next();
            $this->skipNewlines();
            $this->peak = 0;
            if ($this->peek()->is(TokenKind::Punctuation, ':')) {
                $this->next();
                $this->skipNewlines();
                $else = $this->expression($declarative);
                $this->height = $this->taller($height, $token);

                return new Ternary($left, $left, $else, $token->line, $token->column);
            }
            $then = $this->expression($declarative);
            // The line may end after `a ? b`: only a ":" on a later line takes the breaks before it.
            $mark = $this->at;
            $this->skipNewlines();
            $else = new Literal(null, $token->line, $token->column);
            if ($this->peek()->is(TokenKind::Punctuation, ':')) {
                $this->next();
                $this->skipNewlines();
                $else = $this->expression($declarative);
            } else {
                $this->at = $mark;
            }
            $this->height = $this->taller($height, $token);

            return new Ternary($left, $then, $else, $token->line, $token->column);
        }
        $this->height = $height;

        return $left;
    }

    /** The operator at the cursor, including the two-word ones; null when the expression ends here. */
    private function binaryOperator(): ?string
    {
        $token = $this->peek();
        if ($token->is(TokenKind::Word)) {
            $second = $this->peekAt(1);
            if ($token->value === 'not' && $second->is(TokenKind::Word, 'in')) {
                return 'not in';
            }
            if ($token->value === 'starts' && $second->is(TokenKind::Word, 'with')) {
                return 'starts with';
            }
            if ($token->value === 'ends' && $second->is(TokenKind::Word, 'with')) {
                return 'ends with';
            }

            return \in_array($token->value, ['or', 'and', 'in', 'matches'], true) ? $token->value : null;
        }
        if ($token->is(TokenKind::Punctuation) && isset(self::BINARY[$token->value])) {
            return $token->value;
        }

        return null;
    }

    private function consumeOperator(string $op): void
    {
        $this->next();
        if (str_contains($op, ' ')) {
            $this->next();
        }
    }

    private function unary(bool $declarative): Expr
    {
        $token = $this->peek();
        if ($token->is(TokenKind::Word, 'not')) {
            $this->next();
            $this->peak = 0;
            $operand = $this->expression($declarative, self::NOT_PRECEDENCE);
            $this->height = $this->taller(0, $token);

            return new Unary('not', $operand, $token->line, $token->column);
        }
        if ($token->is(TokenKind::Punctuation, '-') || $token->is(TokenKind::Punctuation, '+')) {
            $this->next();
            // Binds tighter than any binary operator but `**`: -a + b is (-a) + b, -2 ** 2 is -(2 ** 2), as in arithmetic.
            $operand = $this->postfix($this->first($declarative), $declarative);
            $height = $this->height;
            // `??` binds tighter than anything, the sign too: -a ?? b is -(a ?? b).
            foreach (['??', '**'] as $tighter) {
                if (!$declarative && $this->peek()->is(TokenKind::Punctuation, $tighter)) {
                    $operator = $this->next();
                    $this->skipNewlines();
                    $this->peak = 0;
                    $right = $this->expression(false, self::BINARY[$tighter] - 1);
                    $height = $this->taller($height, $operator);
                    $operand = new Binary($tighter, $operand, $right, $operator->line, $operator->column);
                }
            }
            $this->height = $height + 1;

            return new Unary($token->value, $operand, $token->line, $token->column);
        }

        return $this->postfix($this->first($declarative), $declarative);
    }

    /** A primary, its height taken: one more than the tallest expression it holds (a list's items, a function's body). */
    private function first(bool $declarative): Expr
    {
        $this->peak = 0;
        $expr = $this->primary($declarative);
        $this->height = $this->peak + 1;

        return $expr;
    }

    /** The height of an operation put on one of height $height and on the expressions parsed since the peak was set to 0. */
    private function taller(int $height, Token $at): int
    {
        $height = max($height, $this->peak) + 1;
        if ($height > self::MAX_HEIGHT) {
            throw new SyntaxError(\sprintf('More than %d operations stand on one another here: give parts of the expression names with let', self::MAX_HEIGHT), $at->line, $at->column);
        }

        return $height;
    }

    private function postfix(Expr $expr, bool $declarative): Expr
    {
        $height = $this->height;
        while (true) {
            $token = $this->peek();
            $this->peak = 0;
            if ($token->is(TokenKind::Punctuation, '.')) {
                $this->next();
                $name = $this->expect(TokenKind::Word);
                $expr = new Member($expr, $name->value, $token->line, $token->column);
            } elseif ($token->is(TokenKind::Punctuation, '[')) {
                $this->next();
                $this->skipNewlines();
                $key = $this->expression();
                $this->skipNewlines();
                $this->expect(TokenKind::Punctuation, ']');
                $expr = new Index($expr, $key, $token->line, $token->column);
            } elseif ($token->is(TokenKind::Punctuation, '(') && !$declarative) {
                $this->next();
                // A call is where its name starts, so a finding about it points at the name.
                $expr = new Call($expr, $this->arguments(), $expr->line, $expr->column);
            } elseif ($token->is(TokenKind::Punctuation, '|')) {
                $this->next();
                $name = $this->expect(TokenKind::Word);
                $args = [];
                if ($this->peek()->is(TokenKind::Punctuation, '(')) {
                    $this->next();
                    $args = $this->arguments();
                }
                $expr = new Filter($expr, $name->value, $args, $token->line, $token->column);
            } elseif ($token->is(TokenKind::Word, 'is')) {
                $this->next();
                $negated = false;
                if ($this->peek()->is(TokenKind::Word, 'not')) {
                    $this->next();
                    $negated = true;
                }
                $name = $this->expect(TokenKind::Word);
                $args = [];
                if ($this->peek()->is(TokenKind::Punctuation, '(')) {
                    $this->next();
                    $args = $this->arguments();
                }
                $expr = new Test($expr, $name->value, $args, $negated, $token->line, $token->column);
            } else {
                $this->height = $height;

                return $expr;
            }
            $height = $this->taller($height, $token);
        }
    }

    /**
     * After the opening parenthesis: `a, b, c)`.
     *
     * @return list<Expr>
     */
    private function arguments(): array
    {
        $args = [];
        $this->skipNewlines();
        while (!$this->peek()->is(TokenKind::Punctuation, ')')) {
            $args[] = $this->expression();
            $this->skipNewlines();
            if (!$this->peek()->is(TokenKind::Punctuation, ')')) {
                $this->expect(TokenKind::Punctuation, ',');
                $this->skipNewlines();
            }
        }
        $this->next();

        return $args;
    }

    private function primary(bool $declarative): Expr
    {
        $token = $this->next();
        switch ($token->kind) {
            case TokenKind::Number:
                return new Literal(self::number($token), $token->line, $token->column);
            case TokenKind::Text:
                return new Str($token->value, $token->line, $token->column);
            case TokenKind::Word:
                return match ($token->value) {
                    'true' => new Literal(true, $token->line, $token->column),
                    'false' => new Literal(false, $token->line, $token->column),
                    'null' => new Literal(null, $token->line, $token->column),
                    'fn' => $this->fnRest($token),
                    'fail' => new FailExpr($this->expression($declarative), $token->line, $token->column),
                    default => $this->word($token, $declarative),
                };
            case TokenKind::Punctuation:
                if ($token->value === '(') {
                    $this->skipNewlines();
                    $expr = $this->expression($declarative);
                    $this->skipNewlines();
                    $this->expect(TokenKind::Punctuation, ')');
                    $this->wrapped[spl_object_id($expr)] = $expr;

                    return $expr;
                }
                if ($token->value === '[') {
                    $items = [];
                    $this->skipNewlines();
                    while (!$this->peek()->is(TokenKind::Punctuation, ']')) {
                        $items[] = $this->expression($declarative);
                        $this->separator(']');
                    }
                    $this->next();

                    return new ListLit($items, $token->line, $token->column);
                }
                if ($token->value === '{') {
                    return $this->map($token, $declarative);
                }
                if ($token->value === '//') {
                    throw new SyntaxError('A comment starts with "#": "//" divides to a whole number', $token->line, $token->column);
                }
                break;
            case TokenKind::Newline:
            case TokenKind::End:
                break;
        }

        throw new SyntaxError(\sprintf('Expected a value, not %s', $token->describe()), $token->line, $token->column);
    }

    /** A number as written, refused when PHP cannot hold it: a whole number past PHP_INT_MAX, a decimal past a float. */
    private static function number(Token $token): int|float
    {
        if (str_contains($token->value, '.') || stripos($token->value, 'e') !== false) {
            $number = (float) $token->value;
            if (!is_finite($number)) {
                throw new SyntaxError('The number is too large', $token->line, $token->column);
            }

            return $number;
        }
        $number = filter_var(ltrim($token->value, '0') === '' ? '0' : ltrim($token->value, '0'), FILTER_VALIDATE_INT);
        if ($number === false) {
            throw new SyntaxError(\sprintf('The whole number is larger than %d: write it as a decimal, or as a string', PHP_INT_MAX), $token->line, $token->column);
        }

        return $number;
    }

    /** A name a statement declares: a variable of `let`, `for` or `catch`. */
    private function variable(): string
    {
        $name = $this->expect(TokenKind::Word);
        if (\in_array($name->value, self::KEYWORDS, true)) {
            throw new SyntaxError(\sprintf('"%s" cannot be a variable name', $name->value), $name->line, $name->column);
        }

        return $name->value;
    }

    private function word(Token $token, bool $declarative): Expr
    {
        if (\in_array($token->value, self::KEYWORDS, true)) {
            throw new SyntaxError(\sprintf('"%s" cannot be used as a value', $token->value), $token->line, $token->column);
        }
        if (!$declarative) {
            return new Name($token->value, $token->line, $token->column);
        }
        // An amount in a declaration (a test's mocked answer): money("9.00") is a value there too.
        if ($token->value === 'money' && $this->peek()->is(TokenKind::Punctuation, '(')) {
            $this->next();
            $amount = $this->expression(true);
            $close = $this->next();
            if (!$close->is(TokenKind::Punctuation, ')')) {
                throw new SyntaxError(\sprintf('Expected ")", not %s', $close->describe()), $close->line, $close->column);
            }

            return new Call(new Name('money', $token->line, $token->column), [$amount], $token->line, $token->column);
        }
        $props = [];
        if ($this->peek()->is(TokenKind::Punctuation, '{')) {
            [$props, $functions, $nested] = $this->declarationBlock();
            if ($functions !== [] || $nested !== []) {
                throw new SyntaxError(\sprintf('"%s" takes options only', $token->value), $token->line, $token->column);
            }
        }

        return new Spec($token->value, $props, $token->line, $token->column);
    }

    /** After the opening brace: `key: value, "key": value, (expr): value }`. */
    private function map(Token $open, bool $declarative): MapLit
    {
        $pairs = [];
        $this->skipNewlines();
        while (!$this->peek()->is(TokenKind::Punctuation, '}')) {
            $token = $this->next();
            if ($token->is(TokenKind::Word) || $token->is(TokenKind::Text) || $token->is(TokenKind::Number)) {
                $key = new Str($token->value, $token->line, $token->column);
            } elseif ($token->is(TokenKind::Punctuation, '(')) {
                $key = $this->expression($declarative);
                $this->expect(TokenKind::Punctuation, ')');
            } else {
                throw new SyntaxError(\sprintf('Expected a key, not %s', $token->describe()), $token->line, $token->column);
            }
            $this->expect(TokenKind::Punctuation, ':');
            $this->skipNewlines();
            $pairs[] = [$key, $this->expression($declarative)];
            $this->separator('}');
        }
        $this->next();

        return new MapLit($pairs, $open->line, $open->column);
    }

    /** @param bool $declarative a bare word is a spec (`text`, `read`, `text { longest: 200 }`), not a variable */
    private function expression(bool $declarative = false, int $precedence = 0): Expr
    {
        $peak = $this->peak;
        $expr = $this->deeper(fn(): Expr => $this->expressionHere($declarative, $precedence));
        $this->peak = max($peak, $this->height);

        return $expr;
    }

    /** @return list<Stmt> */
    private function block(): array
    {
        return $this->deeper($this->blockHere(...));
    }

    /** @return array{array<string, Expr>, array<string, FnExpr>, list<Declaration>} */
    private function declarationBlock(): array
    {
        return $this->deeper($this->declarationBlockHere(...));
    }

    /**
     * @template T
     *
     * @param \Closure(): T $parse
     *
     * @return T
     */
    private function deeper(\Closure $parse): mixed
    {
        if (++$this->depth > self::MAX_DEPTH) {
            $token = $this->peek();
            --$this->depth;

            throw new SyntaxError(\sprintf('The code is nested more than %d deep: split it into functions', self::MAX_DEPTH), $token->line, $token->column);
        }
        try {
            return $parse();
        } finally {
            --$this->depth;
        }
    }

    private function peek(): Token
    {
        return $this->tokens[$this->at];
    }

    private function peekAt(int $ahead): Token
    {
        return $this->tokens[min($this->at + $ahead, \count($this->tokens) - 1)];
    }

    private function next(): Token
    {
        $token = $this->tokens[$this->at];
        if ($token->kind !== TokenKind::End) {
            ++$this->at;
        }

        return $token;
    }

    private function expect(TokenKind $kind, ?string $value = null): Token
    {
        $token = $this->peek();
        if (!$token->is($kind, $value)) {
            $expected = $value !== null ? '"' . $value . '"' : match ($kind) {
                TokenKind::Word => 'a name',
                TokenKind::Number => 'a number',
                TokenKind::Text => 'a string',
                TokenKind::Punctuation => 'punctuation',
                TokenKind::Newline => 'the end of the line',
                TokenKind::End => 'the end of the file',
            };
            throw new SyntaxError(\sprintf('Expected %s, not %s', $expected, $token->describe()), $token->line, $token->column);
        }

        return $this->next();
    }

    /** After an entry of a list or map: a comma, or the end of the line, unless the closing bracket follows. */
    private function separator(string $close): void
    {
        $newline = $this->peek()->is(TokenKind::Newline);
        $this->skipNewlines();
        if ($this->peek()->is(TokenKind::Punctuation, $close)) {
            return;
        }
        if ($this->peek()->is(TokenKind::Punctuation, ',')) {
            $this->next();
            $this->skipNewlines();
        } elseif (!$newline) {
            $this->expect(TokenKind::Punctuation, ',');
        }
    }

    private function skipNewlines(): void
    {
        while ($this->peek()->is(TokenKind::Newline)) {
            $this->next();
        }
    }

    /** Newlines, commas and semicolons between the entries of a block. */
    private function skipSeparators(): void
    {
        while ($this->peek()->is(TokenKind::Newline) || $this->peek()->is(TokenKind::Punctuation, ',') || $this->peek()->is(TokenKind::Punctuation, ';')) {
            $this->next();
        }
    }

    private function endOfLine(): void
    {
        $token = $this->peek();
        if (!$token->is(TokenKind::Newline) && !$token->is(TokenKind::End)) {
            throw new SyntaxError(\sprintf('Expected the end of the line, not %s', $token->describe()), $token->line, $token->column);
        }
    }
}
