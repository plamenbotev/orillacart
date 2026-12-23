<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * The coupon codes of the order.
 */
final readonly class CheckoutCouponsBlock extends CheckoutPartBlock
{
    public static function name(): string
    {
        return 'orillacart/checkout-coupons';
    }
}
