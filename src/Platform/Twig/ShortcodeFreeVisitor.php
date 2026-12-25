<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Twig;

use OrillaCart\Extension\Markup\PageText;
use Twig\Compiler;
use Twig\Environment;
use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\FilterExpression;
use Twig\Node\Node;
use Twig\NodeVisitor\NodeVisitorInterface;

/**
 * What Twig escapes as HTML, by itself or by `|e`, has its "[" as entities too (PageText), in the theme's and the
 * add-ons' templates as in the shop's: WordPress looks for shortcodes in what a block printed. Twig's own `html`
 * escaping cannot be replaced, so what it answers is passed on. The other ways of escaping leave no "[" as it is.
 */
final class ShortcodeFreeVisitor implements NodeVisitorInterface
{
    private const array ESCAPES = ['escape', 'e'];

    public function enterNode(Node $node, Environment $env): Node
    {
        return $node;
    }

    public function leaveNode(Node $node, Environment $env): Node
    {
        if (!$node instanceof FilterExpression || !\in_array($node->getAttribute('name'), self::ESCAPES, true)) {
            return $node;
        }
        $arguments = $node->getNode('arguments');
        $way = $arguments->hasNode('0') ? $arguments->getNode('0') : ($arguments->hasNode('strategy') ? $arguments->getNode('strategy') : null);
        if ($way instanceof ConstantExpression && $way->getAttribute('value') !== 'html') {
            return $node;
        }

        return self::closed($node);
    }

    public function getPriority(): int
    {
        // After Twig's escaper (0), which adds the escaping, and the budget (5), which knows the filters by their names.
        return 10;
    }

    /** What was escaped may be HTML already (a macro's), which stays as it is, or no text at all. */
    public static function passed(mixed $escaped): mixed
    {
        return \is_string($escaped) ? PageText::closed($escaped) : $escaped;
    }

    private static function closed(FilterExpression $escaped): AbstractExpression
    {
        return new class ($escaped) extends AbstractExpression {
            public function __construct(FilterExpression $escaped)
            {
                parent::__construct(['escaped' => $escaped], [], $escaped->getTemplateLine());
            }

            public function compile(Compiler $compiler): void
            {
                $compiler->raw('\\' . ShortcodeFreeVisitor::class . '::passed(')->subcompile($this->getNode('escaped'))->raw(')');
            }
        };
    }
}
