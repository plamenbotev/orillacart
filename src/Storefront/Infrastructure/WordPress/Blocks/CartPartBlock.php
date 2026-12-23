<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\BlockDefinition;
use OrillaCart\Storefront\Infrastructure\WordPress\CartOnPage;
use OrillaCart\Storefront\Infrastructure\WordPress\PartOfPage;

/**
 * One part of the cart, inside a Cart block: drawn by the template of its name (orillacart/cart-items by
 * storefront/_cart_items.html.twig) from the cart that block read. Nothing anywhere else on the site.
 */
abstract readonly class CartPartBlock implements BlockDefinition
{
    public function __construct(
        protected CartOnPage $cart,
        private TemplateRenderer $templates,
    ) {}

    public function render(array $attributes, BlockContext $context): string
    {
        $cart = $this->cart->shown($attributes);
        if ($cart === null) {
            return '';
        }
        $part = substr(static::name(), \strlen('orillacart/'));

        return PartOfPage::of($part, $this->templates->render('storefront/_' . str_replace('-', '_', $part) . '.html.twig', [...$cart, ...$this->more($attributes)]));
    }

    /**
     * What the part's template is given beside the cart.
     *
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    protected function more(array $attributes): array
    {
        return [];
    }
}
