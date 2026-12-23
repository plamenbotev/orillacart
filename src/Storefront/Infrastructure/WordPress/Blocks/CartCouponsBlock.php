<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * The coupon codes entered, and the field for another.
 */
final readonly class CartCouponsBlock extends CartPartBlock
{
    public static function name(): string
    {
        return 'orillacart/cart-coupons';
    }
}
