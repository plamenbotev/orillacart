<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * What stands between the cart and the checkout, or is near: the least order, free shipping, an extension's refusal.
 */
final readonly class CartNoticesBlock extends CartPartBlock
{
    public static function name(): string
    {
        return 'orillacart/cart-notices';
    }
}
