<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * Where the order goes, when not to the billing address.
 */
final readonly class CheckoutShippingAddressBlock extends CheckoutFieldsBlock
{
    public static function name(): string
    {
        return 'orillacart/checkout-shipping-address';
    }
}
