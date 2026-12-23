<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * What is in the cart, each with its price, quantity and a way to remove it.
 */
final readonly class CartItemsBlock extends CartPartBlock
{
    public static function name(): string
    {
        return 'orillacart/cart-items';
    }
}
