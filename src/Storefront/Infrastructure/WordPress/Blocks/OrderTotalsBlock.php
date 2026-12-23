<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * What the order came to: discounts, shipping, taxes, and what was paid and given back.
 */
final readonly class OrderTotalsBlock extends OrderPartBlock
{
    public static function name(): string
    {
        return 'orillacart/order-totals';
    }
}
