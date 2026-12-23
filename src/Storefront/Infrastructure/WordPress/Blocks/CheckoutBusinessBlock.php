<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * The VAT number and the reference of a business, where the shop asks for them.
 */
final readonly class CheckoutBusinessBlock extends CheckoutFieldsBlock
{
    public static function name(): string
    {
        return 'orillacart/checkout-business';
    }
}
