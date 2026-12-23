<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\BlockDefinition;
use OrillaCart\Storefront\Infrastructure\WordPress\BuyingForm;
use OrillaCart\Storefront\Infrastructure\WordPress\ProductForBlock;

/**
 * One part of the form that buys a product, inside an Add to cart block (design 86). Nothing anywhere else.
 */
abstract readonly class BuyingPartBlock implements BlockDefinition
{
    public function __construct(private BuyingForm $form) {}

    public function render(array $attributes, BlockContext $context): string
    {
        return $this->form->part(static::name(), ($attributes['preview'] ?? false) === true ? ProductForBlock::id($attributes, $context) : null);
    }
}
