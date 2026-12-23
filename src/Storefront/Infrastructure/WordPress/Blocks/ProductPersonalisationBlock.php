<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Storefront\Infrastructure\WordPress\BuyingForm;

/**
 * The questions the shop asks for the product, such as an engraving.
 */
final readonly class ProductPersonalisationBlock extends BuyingPartBlock
{
    public static function name(): string
    {
        return BuyingForm::PERSONALISATION;
    }
}
