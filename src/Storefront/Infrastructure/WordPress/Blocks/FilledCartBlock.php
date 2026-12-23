<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\WordPress\BlockMarkup;

/**
 * What the Cart block shows while something is in the cart: its parts, and whatever the owner puts between them.
 */
final readonly class FilledCartBlock extends ArrangedBlock
{
    public static function name(): string
    {
        return 'orillacart/filled-cart';
    }

    public function layout(): string
    {
        return BlockMarkup::of(
            CartItemsBlock::name(),
            CartTotalsBlock::name(),
            CartNoticesBlock::name(),
            CartCouponsBlock::name(),
            CartActionsBlock::name(),
            CartCrossSellsBlock::name(),
        );
    }
}
