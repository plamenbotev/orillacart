<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * The gift cards and the store credit that pay for the order.
 */
final readonly class CheckoutGiftCardsBlock extends CheckoutPartBlock
{
    public static function name(): string
    {
        return 'orillacart/checkout-gift-cards';
    }
}
