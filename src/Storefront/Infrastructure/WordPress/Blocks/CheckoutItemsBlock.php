<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * What is being ordered.
 */
final readonly class CheckoutItemsBlock extends CheckoutPartBlock
{
    public static function name(): string
    {
        return 'orillacart/checkout-items';
    }
}
