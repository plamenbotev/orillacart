<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Storefront;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\FilesystemLoader;
use Twig\Loader\LoaderInterface;
use Twig\Node\EmbedNode;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\IncludeNode;
use Twig\Node\ModuleNode;
use Twig\Node\Node;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\TwigTest;

/**
 * Blocks say what is where, and a template writes one part (design 86). So a storefront template puts another into
 * itself only where that one is a piece named here, and prints a slot only where it is the slot's. A part the owner
 * could want elsewhere, or without, is a block of its own (blocks/), placed by the layout of the block that holds
 * it (HoldsBlocks), never by a template.
 */
final class TemplatesDrawOnePartTest extends TestCase
{
    /**
     * The pieces: what never stands on a page by itself, or is repeated for each item of a part. A new one says why it is no block.
     */
    private const array PIECES = [
        '_stars' => 'the stars of a rating, beside its number',
        '_review' => 'one review, for each of the list',
        '_coupons' => 'the form for a code, the same in the cart\'s part and the checkout\'s',
        '_downloads' => 'the table of files, the same in an order and in the account',
        '_tax_exemption_form' => 'the form for a certificate, the same in the checkout and the account',
        '_checkout_saved_addresses' => 'the choice of a saved address, at the top of the address it fills in',
        '_product_buy' => 'the button of a card',
        '_product_card' => 'one product, for each of a row',
        '_product_row' => 'a row of cards, for each group of products to add to the cart',
    ];

    /** The one template that prints each slot: the block that holds the page's parts, or the part the slot is of. */
    private const array SLOTS = [
        'product_before_form' => '_add_to_cart',
        'product_after_form' => '_add_to_cart',
        'product_after_details' => '_add_to_cart',
        'cart_before' => '_cart',
        'cart_after' => '_cart',
        'cart_after_totals' => '_cart_totals',
        'checkout_before_details' => '_checkout_contact',
        'checkout_after_details' => '_checkout_account',
        'checkout_after_billing' => '_checkout_billing_address',
        'checkout_after_shipping' => '_checkout_shipping_address',
        'checkout_before_place_order' => '_checkout_place_order',
        'account_after' => '_account',
        'receipt_after' => '_order',
    ];

    public function testATemplateHoldsOnlyPiecesAndTheSlotsThatAreItsOwn(): void
    {
        $folder = \dirname(__DIR__, 3) . '/templates';
        $twig = self::twig(new FilesystemLoader([$folder]));
        $files = glob($folder . '/storefront/*.html.twig');
        self::assertNotEmpty($files);
        $pieces = $slots = $wrong = [];
        foreach ($files as $file) {
            $name = basename($file, '.html.twig');
            $found = self::placed($twig, 'storefront/' . $name . '.html.twig');
            $wrong = [...$wrong, ...self::mistakes($name, $found)];
            $pieces = [...$pieces, ...$found['templates']];
            foreach ($found['slots'] as $slot) {
                $slots[$slot][] = $name;
            }
        }

        self::assertSame([], $wrong);
        self::assertSame([], array_values(array_diff(array_keys(self::PIECES), $pieces)), 'a piece no template holds leaves the list');
        self::assertEqualsCanonicalizing(array_map(static fn(string $template): array => [$template], self::SLOTS), $slots, 'each slot is printed once');
    }

    /**
     * @return iterable<string, array{string, non-empty-string}>
     */
    public static function layouts(): iterable
    {
        yield 'a part placed beside another' => ['{% include "storefront/_cart_items.html.twig" %}', 'note places _cart_items'];
        yield 'the same as a function' => ['{{ include("storefront/_cart_items.html.twig") }}', 'note places _cart_items'];
        yield 'the same inside a condition' => ['{% if true %}{% include "storefront/_cart_items.html.twig" %}{% endif %}', 'note places _cart_items'];
        yield 'an embedded part' => ['{% embed "storefront/_cart_items.html.twig" %}{% endembed %}', 'note places _cart_items'];
        yield 'a page to fill in' => ['{% extends "storefront/_cart.html.twig" %}', 'note places _cart'];
        yield 'a template named as it runs' => ['{% include part %}', 'note places a template it names as it runs'];
        yield 'a slot of another\'s' => ['{{ slot("cart_after") }}', 'note prints the slot cart_after'];
        yield 'a slot named as it runs' => ['{{ slot(where) }}', 'note prints the slot it names as it runs'];
    }

    /**
     * @param non-empty-string $mistake
     */
    #[DataProvider('layouts')]
    public function testATemplateThatLaysOutAPageIsRefused(string $template, string $mistake): void
    {
        $twig = self::twig(new ArrayLoader(['note' => $template]));

        self::assertStringStartsWith($mistake, self::mistakes('note', self::placed($twig, 'note'))[0] ?? 'nothing');
    }

    /**
     * @param array{templates: list<string>, slots: list<string>} $found
     *
     * @return list<string>
     */
    private static function mistakes(string $name, array $found): array
    {
        $wrong = [];
        foreach ($found['templates'] as $template) {
            if (!isset(self::PIECES[$template])) {
                $wrong[] = "{$name} places {$template}: make it a block, and put it in the layout of the block that holds both";
            }
        }
        foreach ($found['slots'] as $slot) {
            if ((self::SLOTS[$slot] ?? null) !== $name) {
                $wrong[] = "{$name} prints the slot {$slot}: a slot is printed by the block or the part it is of alone";
            }
        }

        return $wrong;
    }

    /**
     * What a template puts into itself: other templates by name, and slots. Macros it imports write nothing by
     * themselves.
     *
     * @return array{templates: list<string>, slots: list<string>}
     */
    private static function placed(Environment $twig, string $template): array
    {
        $found = ['templates' => [], 'slots' => []];
        self::walk($twig->parse($twig->tokenize($twig->getLoader()->getSourceContext($template))), $found);

        return $found;
    }

    /**
     * @param array{templates: list<string>, slots: list<string>} $found
     */
    private static function walk(Node $node, array &$found): void
    {
        $called = $node instanceof FunctionExpression ? $node->getAttribute('name') : null;
        $first = $called === null || !$node->hasNode('arguments') ? null : array_first(iterator_to_array($node->getNode('arguments')));
        if ($node instanceof ModuleNode) {
            if ($node->hasNode('parent')) {
                $found['templates'][] = self::named($node->getNode('parent'));
            }
            // What {% embed %} fills in is a template of its own, kept beside the one it is in, which names its page.
            $embedded = $node->getAttribute('embedded_templates');
            if ($embedded instanceof Node) {
                self::walk($embedded, $found);
            }
        } elseif ($node instanceof IncludeNode && !$node instanceof EmbedNode && $node->hasNode('expr')) {
            $found['templates'][] = self::named($node->getNode('expr'));
        } elseif (\in_array($called, ['include', 'source', 'block'], true)) {
            $found['templates'][] = self::named($first);
        } elseif ($called === 'slot') {
            $found['slots'][] = self::named($first, 'it names as it runs');
        }
        foreach ($node as $child) {
            self::walk($child, $found);
        }
    }

    private static function named(mixed $node, string $otherwise = 'a template it names as it runs'): string
    {
        $name = $node instanceof ConstantExpression ? $node->getAttribute('value') : null;

        return \is_string($name) ? basename($name, '.html.twig') : $otherwise;
    }

    /** Twig reading the templates without the shop's own functions, which are only names here. */
    private static function twig(LoaderInterface $loader): Environment
    {
        $twig = new Environment($loader);
        $twig->registerUndefinedFunctionCallback(static fn(string $name): TwigFunction => new TwigFunction($name, null, ['is_variadic' => true]));
        $twig->registerUndefinedFilterCallback(static fn(string $name): TwigFilter => new TwigFilter($name, null, ['is_variadic' => true]));
        $twig->registerUndefinedTestCallback(static fn(string $name): TwigTest => new TwigTest($name, null, ['is_variadic' => true]));

        return $twig;
    }
}
