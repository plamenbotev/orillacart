<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Cart\Application\Dto\CartView;
use OrillaCart\Storefront\Infrastructure\WordPress\LinePictures;

/**
 * What is in the cart, each with its price, quantity and a way to remove it.
 */
final readonly class CartItemsBlock extends CartPartBlock
{
    public static function name(): string
    {
        return 'orillacart/cart-items';
    }

    protected function read(): array
    {
        $cart = $this->cart->shown()['cart'] ?? null;

        return ['pictures' => $cart instanceof CartView ? LinePictures::of($cart->lines) : []];
    }
}
