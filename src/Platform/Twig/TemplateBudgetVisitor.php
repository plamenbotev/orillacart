<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Twig;

use Twig\Compiler;
use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Node\BlockNode;
use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Expression\ArrowFunctionExpression;
use Twig\Node\Expression\Binary\ConcatBinary;
use Twig\Node\Expression\Binary\EqualBinary;
use Twig\Node\Expression\Binary\GreaterBinary;
use Twig\Node\Expression\Binary\GreaterEqualBinary;
use Twig\Node\Expression\Binary\InBinary;
use Twig\Node\Expression\Binary\LessBinary;
use Twig\Node\Expression\Binary\LessEqualBinary;
use Twig\Node\Expression\Binary\NotEqualBinary;
use Twig\Node\Expression\Binary\NotInBinary;
use Twig\Node\Expression\Binary\RangeBinary;
use Twig\Node\Expression\Binary\SpaceshipBinary;
use Twig\Node\Expression\FilterExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\ForNode;
use Twig\Node\IfNode;
use Twig\Node\MacroNode;
use Twig\Node\ModuleNode;
use Twig\Node\Node;
use Twig\Node\Nodes;
use Twig\Node\PrintNode;
use Twig\Node\SetNode;
use Twig\NodeVisitor\NodeVisitorInterface;

/**
 * In an untrusted folder's template, `range` and `..`, `number_format`, `format`, `replace` and `~` become
 * TemplateBudgetExtension's capped ones, every `for` turn, macro call and arrow function call counts against the
 * render's budget, every `set` checks the memory, and the template's body and each block nest. It
 * runs after the sandbox has seen the names, so the policy allows them as the template wrote them. The plugin's
 * and the theme's templates are left alone.
 */
final class TemplateBudgetVisitor implements NodeVisitorInterface
{
    private const array FILTERS = ['number_format', 'format', 'replace', 'join', 'split', 'batch', 'json_encode'];
    /** Functions that make one text of what they are handed: every argument is weighed. */
    private const array WEIGHED_FUNCTIONS = ['json_data'];

    private bool $extension = false;

    public function enterNode(Node $node, Environment $env): Node
    {
        if ($node instanceof ModuleNode) {
            $this->extension = SandboxedSources::budgeted($node->getSourceContext()?->getPath() ?? '');
        }

        return $node;
    }

    public function leaveNode(Node $node, Environment $env): Node
    {
        if (!$this->extension) {
            return $node;
        }
        $line = $node->getTemplateLine();
        if ($node instanceof RangeBinary) {
            return new FunctionExpression(self::function($env, 'range', $node), new Nodes([$node->getNode('left'), $node->getNode('right')]), $line);
        }
        if ($node instanceof FunctionExpression && $node->getAttribute('name') === 'range') {
            return new FunctionExpression(self::function($env, 'range', $node), $node->getNode('arguments'), $line);
        }
        if ($node instanceof FunctionExpression && \in_array($node->getAttribute('name'), self::WEIGHED_FUNCTIONS, true)) {
            $arguments = [];
            foreach ($node->getNode('arguments') as $key => $argument) {
                $arguments[$key] = $argument instanceof AbstractExpression ? self::taken($node->getAttribute('name'), $argument, $line) : $argument;
            }
            $node->setNode('arguments', new Nodes($arguments));

            return $node;
        }
        // What every filter is handed is within the budget, and the clock is read: a text turned over by a row of
        // filters, with no loop around them, is stopped as a loop is.
        if ($node instanceof FilterExpression && ($value = $node->getNode('node')) instanceof AbstractExpression) {
            $filter = $node->getAttribute('name');
            $node->setNode('node', self::taken(\is_string($filter) ? $filter : '', $value, $line));
        }
        if ($node instanceof PrintNode && ($value = $node->getNode('expr')) instanceof AbstractExpression) {
            $node->setNode('expr', self::taken('', $value, $line));

            return $node;
        }
        if ($node instanceof FilterExpression && \in_array($node->getAttribute('name'), self::FILTERS, true) && ($value = $node->getNode('node')) instanceof AbstractExpression) {
            $name = TemplateBudgetExtension::PREFIX . $node->getAttribute('name');
            $filter = $env->getFilter($name) ?? throw new SyntaxError('The untrusted templates\' budget is not available here.', $line, $node->getSourceContext());

            return new FilterExpression($value, $filter, $node->getNode('arguments'), $line);
        }
        if ($node instanceof ConcatBinary) {
            return self::concat($node->getNode('left'), $node->getNode('right'), $line);
        }
        if ($node instanceof SetNode) {
            $after = [$node];
            foreach ($node->getNode('names') as $name) {
                if ($name->hasAttribute('name') && \is_string($name->getAttribute('name'))) {
                    $after[] = self::statement('holds($context[' . var_export($name->getAttribute('name'), true) . '] ?? null)', $line);
                }
            }

            return new Nodes($after);
        }
        // A macro is its template's too: a file of macros the shop's templates import runs without being shown,
        // so its macros nest as its blocks would (on the clock, and counted as the untrusted template's taking part).
        if ($node instanceof MacroNode) {
            $node->setNode('body', new Nodes([self::statement('nest();' . "\n" . 'try {', $line), self::tick($line), $node->getNode('body'), self::raw('} finally { $this->env->getExtension(' . var_export(TemplateBudgetExtension::class, true) . ')->unnest(); }', $line)]));

            return $node;
        }
        // `in` reads a whole list each time it is asked: the clock is read, and turns are counted by its size.
        if (($node instanceof InBinary || $node instanceof NotInBinary) && ($right = $node->getNode('right')) instanceof AbstractExpression) {
            $node->setNode('right', self::searched($right, $line));

            return $node;
        }
        // Comparing two lists reads them through as well (`a == b`, `a < b`, `a <=> b`).
        if (($node instanceof EqualBinary || $node instanceof NotEqualBinary || $node instanceof LessBinary || $node instanceof LessEqualBinary || $node instanceof GreaterBinary || $node instanceof GreaterEqualBinary || $node instanceof SpaceshipBinary) && ($right = $node->getNode('right')) instanceof AbstractExpression) {
            $node->setNode('right', self::searched($right, $line));

            return $node;
        }
        if ($node instanceof BlockNode || $node instanceof ModuleNode) {
            $node->setNode('body', new Nodes([self::statement('nest();' . "\n" . 'try {', $line), $node->getNode('body'), self::raw('} finally { $this->env->getExtension(' . var_export(TemplateBudgetExtension::class, true) . ')->unnest(); }', $line)]));
        }
        if ($node instanceof IfNode) {
            return new Nodes([self::statement('watch();', $line), $node, self::statement('watch();', $line)]);
        }
        if ($node instanceof ForNode) {
            $node->setNode('body', new Nodes([self::tick($line), $node->getNode('body')]));
        }
        if ($node instanceof ArrowFunctionExpression && ($expr = $node->getNode('expr')) instanceof AbstractExpression) {
            $node->setNode('expr', self::ticked($expr, $line));
        }

        return $node;
    }

    public function getPriority(): int
    {
        // After the sandbox's (0), which checks the names the template wrote.
        return 5;
    }

    private static function function(Environment $env, string $name, Node $node): \Twig\TwigFunction
    {
        return $env->getFunction(TemplateBudgetExtension::PREFIX . $name) ?? throw new SyntaxError('The untrusted templates\' budget is not available here.', $node->getTemplateLine(), $node->getSourceContext());
    }

    /** A statement counting one turn. */
    private static function tick(int $line): Node
    {
        return self::statement('tick();', $line);
    }

    /** A statement calling the budget: `$this->env->getExtension(…)->` and then $call. */
    private static function statement(string $call, int $line): Node
    {
        return self::raw('$this->env->getExtension(' . var_export(TemplateBudgetExtension::class, true) . ')->' . (str_ends_with($call, '{') || str_ends_with($call, ';') ? $call : $call . ';'), $line);
    }

    /** A line of PHP of this class's own making, never of a template's. */
    private static function raw(string $code, int $line): Node
    {
        return new class ($code, $line) extends Node {
            public function __construct(private readonly string $code, int $line)
            {
                parent::__construct([], [], $line);
            }

            public function compile(Compiler $compiler): void
            {
                $compiler->write($this->code . "\n");
            }
        };
    }

    /** `left ~ right`, by the budget's concat. */
    private static function concat(Node $left, Node $right, int $line): AbstractExpression
    {
        return new class ($left, $right, $line) extends AbstractExpression {
            public function __construct(Node $left, Node $right, int $line)
            {
                parent::__construct(['left' => $left, 'right' => $right], [], $line);
            }

            public function compile(Compiler $compiler): void
            {
                $compiler->raw('$this->env->getExtension(')->repr(TemplateBudgetExtension::class)->raw(')->concat(')->subcompile($this->getNode('left'))->raw(', ')->subcompile($this->getNode('right'))->raw(')');
            }
        };
    }

    /** The value, as the budget lets a filter or function of that name take it, or a print (the name empty). */
    private static function taken(string $by, AbstractExpression $value, int $line): AbstractExpression
    {
        return new class ($by, $value, $line) extends AbstractExpression {
            public function __construct(private readonly string $by, AbstractExpression $value, int $line)
            {
                parent::__construct(['value' => $value], [], $line);
            }

            public function compile(Compiler $compiler): void
            {
                $compiler->raw('$this->env->getExtension(')->repr(TemplateBudgetExtension::class)->raw(')->taken(')->repr($this->by)->raw(', ')->subcompile($this->getNode('value'))->raw(')');
            }
        };
    }

    /** What `in` looks through, handed to the budget first and given back. */
    private static function searched(AbstractExpression $value, int $line): AbstractExpression
    {
        return new class ($value, $line) extends AbstractExpression {
            public function __construct(AbstractExpression $value, int $line)
            {
                parent::__construct(['value' => $value], [], $line);
            }

            public function compile(Compiler $compiler): void
            {
                $compiler->raw('$this->env->getExtension(')->repr(TemplateBudgetExtension::class)->raw(')->searched(')->subcompile($this->getNode('value'))->raw(')');
            }
        };
    }

    /** The expression, counting one turn first. */
    private static function ticked(AbstractExpression $expr, int $line): AbstractExpression
    {
        return new class ($expr, $line) extends AbstractExpression {
            public function __construct(AbstractExpression $expr, int $line)
            {
                parent::__construct(['expr' => $expr], [], $line);
            }

            public function compile(Compiler $compiler): void
            {
                $compiler->raw('($this->env->getExtension(')->repr(TemplateBudgetExtension::class)->raw(')->tick() ?? ')->subcompile($this->getNode('expr'))->raw(')');
            }
        };
    }
}
