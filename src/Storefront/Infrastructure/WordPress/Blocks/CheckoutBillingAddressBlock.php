<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * Whom the order is for, with the questions asked of them.
 */
final readonly class CheckoutBillingAddressBlock extends CheckoutFieldsBlock
{
    public static function name(): string
    {
        return 'orillacart/checkout-billing-address';
    }
}
