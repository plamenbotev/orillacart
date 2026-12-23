<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * Thanks the customer for the order they placed, or says it was not completed; nothing in their account.
 */
final readonly class OrderThanksBlock extends OrderPartBlock
{
    public static function name(): string
    {
        return 'orillacart/order-thanks';
    }
}
