<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Twig;

use Twig\Attribute\YieldReady;
use Twig\Compiler;
use Twig\Extension\CoreExtension;
use Twig\Node\Node;

/**
 * A piece of an extension's template, printed through ScriptFreeHtml (design 73): its output is captured as Twig's
 * own `{% apply %}` captures it, cleaned, and printed.
 */
#[YieldReady]
final class ScriptFreeOutputNode extends Node
{
    /** @param string $extension whose template it is: its own data attributes and scripts stay */
    public function __construct(Node $body, private readonly string $extension)
    {
        parent::__construct(['body' => $body], [], $body->getTemplateLine());
    }

    public function compile(Compiler $compiler): void
    {
        $useYield = $compiler->getEnvironment()->useYield();
        // Twig's class by CoreExtension::class, not by its name in a string: the release prefixes the libraries, and
        // a name inside a string stays as written, for a class the release does not have.
        $compiler
            ->write('yield \\' . ScriptFreeHtml::class . '::clean(')
            ->raw($useYield ? "implode('', iterator_to_array(" : '\\' . CoreExtension::class . '::captureOutput(')
            ->raw("(function () use (&\$context, \$macros, \$blocks) {\n")
            ->indent()
            ->subcompile($this->getNode('body'))
            ->write("return; yield;\n")
            ->outdent()
            ->write('})()')
            ->raw($useYield ? ', false))' : ')')
            ->raw(', ')
            ->string($this->extension)
            ->raw(");\n");
    }
}
