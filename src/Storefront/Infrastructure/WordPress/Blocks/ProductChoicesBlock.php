<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Storefront\Infrastructure\WordPress\BuyingForm;

/**
 * The choices the product is bought with: its options, or those of a bundle's items.
 */
final readonly class ProductChoicesBlock extends BuyingPartBlock
{
    public static function name(): string
    {
        return BuyingForm::CHOICES;
    }
}
