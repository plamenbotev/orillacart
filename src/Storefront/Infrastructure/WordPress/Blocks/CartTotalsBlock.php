<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * What the cart comes to: the subtotal, the discount, and the tax and shipping estimated so far.
 */
final readonly class CartTotalsBlock extends CartPartBlock
{
    public static function name(): string
    {
        return 'orillacart/cart-totals';
    }
}
