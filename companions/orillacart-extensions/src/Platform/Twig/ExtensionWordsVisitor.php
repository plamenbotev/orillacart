<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Twig;

use OrillaCart\Scripting\Application\Compiler;
use OrillaCart\Shared\View\TemplateNames;
use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\ModuleNode;
use Twig\Node\Node;
use Twig\Node\Nodes;
use Twig\NodeVisitor\NodeVisitorInterface;

/**
 * In an extension's template, `__`, `_x`, `_n` and `_nx` become the same calls of the extension's words
 * (design 57), and `asset` the extension's file served (design 59): `__("Free shipping")` reads `extension__("payfast", "Free shipping")`, so the extension's
 * translations come first and the plugin's after. The words must be written as strings, as in its scripts. It runs
 * after the sandbox has seen the names, so the policy allows the calls as the template wrote them. The plugin's
 * and the theme's templates are left alone.
 */
final class ExtensionWordsVisitor implements NodeVisitorInterface
{
    /** What the call becomes: the extension's lookup of the same name. */
    public const string PREFIX = 'extension';
    /** `asset('portal.js')`: the extension's file under assets/, served (design 59); the name written as a string. */
    public const string ASSET = 'asset';
    /** The calls bound to the extension, each with the arguments that must be written as strings. */
    private const array BOUND = [self::ASSET => [0, null, null]];

    /**
     * The shop's template each slot is in. An extension's override of that template is the one place its templates
     * fill the slot from, and with the name alone: the shop gives the slot what it gave the page
     * (ShopExtension::GIVEN). A template that chose the arguments would hand the other extensions' slots a
     * customer or an order it made up, and print what they answer.
     */
    public const array SLOT_TEMPLATES = [
        'account_after' => 'storefront/account.html.twig',
        'cart_after' => 'storefront/cart.html.twig',
        'cart_after_totals' => 'storefront/cart.html.twig',
        'cart_before' => 'storefront/cart.html.twig',
        'checkout_after_billing' => 'storefront/checkout.html.twig',
        'checkout_after_details' => 'storefront/checkout.html.twig',
        'checkout_after_shipping' => 'storefront/checkout.html.twig',
        'checkout_before_details' => 'storefront/checkout.html.twig',
        'checkout_before_place_order' => 'storefront/_checkout_summary.html.twig',
        'email_after_order' => 'emails/_order.html.twig',
        'product_after_details' => 'storefront/_product_form.html.twig',
        'product_after_form' => 'storefront/_product_form.html.twig',
        'product_before_form' => 'storefront/_product_form.html.twig',
        'receipt_after' => 'storefront/receipt.html.twig',
    ];

    private ?string $extension = null;
    private string $template = '';

    public function enterNode(Node $node, Environment $env): Node
    {
        if ($node instanceof ModuleNode) {
            $this->extension = TemplateNames::extensionOfSource($node->getSourceContext()?->getPath() ?? '');
            $this->template = $node->getSourceContext()?->getName() ?? '';
        }

        return $node;
    }

    public function leaveNode(Node $node, Environment $env): Node
    {
        if ($this->extension === null || !$node instanceof FunctionExpression) {
            return $node;
        }
        $name = $node->getAttribute('name');
        if ($name === 'slot') {
            return $this->slotOfThisTemplate($node, $env);
        }
        $bound = Compiler::WORDS + self::BOUND;
        if (!\is_string($name) || !isset($bound[$name])) {
            return $node;
        }
        $line = $node->getTemplateLine();
        $args = [];
        foreach ($node->getNode('arguments') as $key => $arg) {
            if (!\is_int($key)) {
                throw new SyntaxError(\sprintf('"%s" takes its arguments in order, not by name.', $name), $line, $node->getSourceContext());
            }
            $args[] = $arg;
        }
        foreach ($bound[$name] as $index) {
            if ($index === null) {
                continue;
            }
            $arg = $args[$index] ?? null;
            if (!$arg instanceof ConstantExpression || !\is_string($arg->getAttribute('value'))) {
                throw new SyntaxError($name === self::ASSET
                    ? 'asset() takes the file\'s name written as a string ("portal.js"), so the check can see the file is in the package.'
                    : \sprintf('"%s" takes the words themselves, written as a string, so they can be listed for translators: put the values in after, as __("%%s left")|replace({"%%s": count}).', $name), $line, $node->getSourceContext());
            }
        }

        return new FunctionExpression($env->getFunction(self::PREFIX . $name) ?? throw new SyntaxError($name === self::ASSET ? 'The extensions\' assets are not available here.' : 'The extensions\' words are not available here.', $line, $node->getSourceContext()), new Nodes([new ConstantExpression($this->extension, $line), ...$args]), $line);
    }

    /** `slot("name")` in an extension's template: only in its override of the shop's template the slot is in, and the name alone. */
    private function slotOfThisTemplate(FunctionExpression $node, Environment $env): FunctionExpression
    {
        $first = null;
        $count = 0;
        foreach ($node->getNode('arguments') as $key => $argument) {
            $first = $key === 0 ? $argument : $first;
            ++$count;
        }
        $slot = $first instanceof ConstantExpression ? $first->getAttribute('value') : null;
        if (!\is_string($slot) || !isset(self::SLOT_TEMPLATES[$slot])) {
            throw new SyntaxError('slot() takes the slot\'s name written as a string, one of the shop\'s slots.', $node->getTemplateLine(), $node->getSourceContext());
        }
        if (self::SLOT_TEMPLATES[$slot] !== $this->template) {
            throw new SyntaxError(\sprintf('slot("%s") is filled from %s, the shop\'s or an override of it: an extension adds to the slot with `slot "%s" { template: … }`, its other templates do not fill it.', $slot, self::SLOT_TEMPLATES[$slot], $slot), $node->getTemplateLine(), $node->getSourceContext());
        }
        if ($count !== 1) {
            throw new SyntaxError(\sprintf('slot("%s") is written with the name alone in an extension\'s template: the shop gives the slot what it gave the page.', $slot), $node->getTemplateLine(), $node->getSourceContext());
        }

        return new FunctionExpression($env->getFunction(ShopExtension::EXTENSION_SLOT) ?? throw new SyntaxError('The shop\'s slots are not available here.', $node->getTemplateLine(), $node->getSourceContext()), new Nodes([new ConstantExpression($slot, $node->getTemplateLine())]), $node->getTemplateLine());
    }

    public function getPriority(): int
    {
        // After the sandbox's (0), which checks the names the template wrote.
        return 5;
    }
}
