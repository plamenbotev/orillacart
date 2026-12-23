<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\HoldsBlocks;

/**
 * One of the states a page of the shop shows in turn (design 86): the blocks the owner put in it, or its layout.
 */
abstract readonly class ArrangedBlock implements HoldsBlocks
{
    public function render(array $attributes, BlockContext $context): string
    {
        return $context->inside($this->layout());
    }
}
