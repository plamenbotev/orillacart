<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * What the shop and its add-ons ask about the order itself.
 */
final readonly class CheckoutQuestionsBlock extends CheckoutFieldsBlock
{
    public static function name(): string
    {
        return 'orillacart/checkout-questions';
    }
}
