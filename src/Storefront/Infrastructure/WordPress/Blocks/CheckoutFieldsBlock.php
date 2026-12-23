<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * A part of the checkout the shopper fills in: the script leaves it as it is when the totals change, with what they
 * typed.
 */
abstract readonly class CheckoutFieldsBlock extends CheckoutPartBlock
{
    protected function drawnAnew(): bool
    {
        return false;
    }
}
