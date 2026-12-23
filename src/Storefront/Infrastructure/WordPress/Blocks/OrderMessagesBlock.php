<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * The customer's note, and what the shop wrote to them.
 */
final readonly class OrderMessagesBlock extends OrderPartBlock
{
    public static function name(): string
    {
        return 'orillacart/order-messages';
    }
}
