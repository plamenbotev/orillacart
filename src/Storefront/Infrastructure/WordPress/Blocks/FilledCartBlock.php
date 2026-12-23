<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\HoldsBlocks;

/**
 * What the Cart block shows while something is in the cart: its parts, and whatever the owner puts between them.
 */
final readonly class FilledCartBlock implements HoldsBlocks
{
    public static function name(): string
    {
        return 'orillacart/filled-cart';
    }

    public function layout(): string
    {
        return implode("\n", array_map(static fn(string $block): string => "<!-- wp:{$block} /-->", [
            CartItemsBlock::name(),
            CartTotalsBlock::name(),
            CartNoticesBlock::name(),
            CartCouponsBlock::name(),
            CartActionsBlock::name(),
            CartCrossSellsBlock::name(),
        ]));
    }

    public function render(array $attributes, BlockContext $context): string
    {
        return $context->inside($this->layout());
    }
}
