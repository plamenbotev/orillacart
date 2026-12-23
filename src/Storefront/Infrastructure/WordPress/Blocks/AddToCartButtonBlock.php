<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Storefront\Infrastructure\WordPress\BuyingForm;

/**
 * The button that puts the product in the cart.
 */
final readonly class AddToCartButtonBlock extends BuyingPartBlock
{
    public static function name(): string
    {
        return BuyingForm::BUTTON;
    }
}
