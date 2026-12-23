<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\WordPress\BlockContext;

/**
 * The button that places the order, after whatever an order needs and the page left out.
 */
final readonly class CheckoutPlaceOrderBlock extends CheckoutPartBlock
{
    public static function name(): string
    {
        return 'orillacart/checkout-place-order';
    }

    public function render(array $attributes, BlockContext $context): string
    {
        $button = parent::render($attributes, $context);

        return $button === '' ? '' : $this->checkout->putBack() . $button;
    }
}
