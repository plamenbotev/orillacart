<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * The ways to pay for the order.
 */
final readonly class CheckoutPaymentBlock extends CheckoutPartBlock
{
    public static function name(): string
    {
        return 'orillacart/checkout-payment';
    }
}
