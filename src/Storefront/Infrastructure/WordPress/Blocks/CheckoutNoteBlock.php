<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * The customer's words about the order.
 */
final readonly class CheckoutNoteBlock extends CheckoutFieldsBlock
{
    public static function name(): string
    {
        return 'orillacart/checkout-note';
    }
}
