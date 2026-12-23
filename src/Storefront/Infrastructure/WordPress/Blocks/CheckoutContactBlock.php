<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * Who orders: their email, the boxes about it, and the way to log in.
 */
final readonly class CheckoutContactBlock extends CheckoutFieldsBlock
{
    public static function name(): string
    {
        return 'orillacart/checkout-contact';
    }
}
