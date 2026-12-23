<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * Where the order is billed and sent.
 */
final readonly class OrderAddressesBlock extends OrderPartBlock
{
    public static function name(): string
    {
        return 'orillacart/order-addresses';
    }
}
