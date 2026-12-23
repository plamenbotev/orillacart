<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * What the order comes to.
 */
final readonly class CheckoutTotalsBlock extends CheckoutPartBlock
{
    public static function name(): string
    {
        return 'orillacart/checkout-totals';
    }
}
