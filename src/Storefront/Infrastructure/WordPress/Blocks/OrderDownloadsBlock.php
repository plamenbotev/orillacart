<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * The files the customer bought with the order; nothing when it has none.
 */
final readonly class OrderDownloadsBlock extends OrderPartBlock
{
    public static function name(): string
    {
        return 'orillacart/order-downloads';
    }
}
