<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * An account made with the order, or the addresses kept in the one there is.
 */
final readonly class CheckoutAccountBlock extends CheckoutFieldsBlock
{
    public static function name(): string
    {
        return 'orillacart/checkout-account';
    }
}
