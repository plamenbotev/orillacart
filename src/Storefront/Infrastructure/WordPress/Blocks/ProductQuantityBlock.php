<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Storefront\Infrastructure\WordPress\BuyingForm;

/**
 * How many to buy; one at a time where the form has no such block.
 */
final readonly class ProductQuantityBlock extends BuyingPartBlock
{
    public static function name(): string
    {
        return BuyingForm::QUANTITY;
    }
}
