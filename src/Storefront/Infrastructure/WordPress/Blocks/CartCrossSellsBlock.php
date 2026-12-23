<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Storefront\Infrastructure\WordPress\CartOnPage;
use OrillaCart\Storefront\Infrastructure\WordPress\Merchandise;
use OrillaCart\Storefront\Infrastructure\WordPress\ProductCards;

/**
 * The products the shop offers with those in the cart (cross-sells).
 */
final readonly class CartCrossSellsBlock extends CartPartBlock
{
    public function __construct(
        CartOnPage $cart,
        TemplateRenderer $templates,
        private Merchandise $merchandise,
        private ProductCards $cards,
    ) {
        parent::__construct($cart, $templates);
    }

    public static function name(): string
    {
        return 'orillacart/cart-cross-sells';
    }

    protected function read(): array
    {
        return ['products' => $this->cards->cards($this->merchandise->crossSells($this->cart->productIds()))];
    }

    protected function settings(array $attributes): array
    {
        $title = \is_string($attributes['title'] ?? null) ? trim($attributes['title']) : '';

        return ['title' => $title === '' ? __('You may also need', 'orillacart') : $title];
    }
}
