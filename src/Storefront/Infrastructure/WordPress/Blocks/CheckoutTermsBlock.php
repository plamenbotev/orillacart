<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * The terms of sale to accept, where the shop asks for it.
 */
final readonly class CheckoutTermsBlock extends CheckoutFieldsBlock
{
    public static function name(): string
    {
        return 'orillacart/checkout-terms';
    }
}
