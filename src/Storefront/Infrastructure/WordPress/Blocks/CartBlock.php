<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Cart\Application\Dto\CartView;
use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\BlockMarkup;
use OrillaCart\Shared\WordPress\HoldsBlocks;
use OrillaCart\Storefront\Infrastructure\WordPress\CartOnPage;
use OrillaCart\Storefront\Infrastructure\WordPress\Hooks\PrivatePages;
use OrillaCart\Storefront\Infrastructure\WordPress\ShopLinks;

/**
 * The cart page (design 86): one block for a cart with something in it and one for an empty cart, of which the page
 * shows the one that holds. The shopper's own, on whatever page it is: page caches keep none of it.
 */
final readonly class CartBlock implements HoldsBlocks
{
    public function __construct(
        private CartOnPage $cart,
        private ShopLinks $links,
        private TemplateRenderer $templates,
    ) {}

    public static function name(): string
    {
        return 'orillacart/cart';
    }

    public function layout(): string
    {
        return BlockMarkup::of(FilledCartBlock::name(), EmptyCartBlock::name());
    }

    public function render(array $attributes, BlockContext $context): string
    {
        $links = $this->links->pages();
        if ($links['cart'] === null) {
            return $this->templates->render('storefront/catalog-only.html.twig', ['links' => $links]);
        }
        PrivatePages::markPrivate();

        return $this->cart->during(function (CartView $cart) use ($context): string {
            $state = $cart->lines === [] ? EmptyCartBlock::name() : FilledCartBlock::name();

            return $this->templates->render('storefront/_cart.html.twig', ['state' => $state, 'inside' => $context->state($state, $this->layout())]);
        });
    }
}
