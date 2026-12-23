<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\BlockDefinition;
use OrillaCart\Storefront\Infrastructure\WordPress\BuyingForm;
use OrillaCart\Storefront\Infrastructure\WordPress\ProductForBlock;

/**
 * Asks to hear when the product, or the chosen variation, is back; under the form where the block is in the form that buys it.
 */
final readonly class ProductBackInStockBlock implements BlockDefinition
{
    public function __construct(private BuyingForm $form) {}

    public static function name(): string
    {
        return 'orillacart/product-back-in-stock';
    }

    public function render(array $attributes, BlockContext $context): string
    {
        $id = ProductForBlock::id($attributes, $context);

        return $id === null ? '' : $this->form->backInStock($id);
    }
}
