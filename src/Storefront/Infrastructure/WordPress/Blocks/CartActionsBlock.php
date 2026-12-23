<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * The way to the checkout, and back to the shop.
 */
final readonly class CartActionsBlock extends CartPartBlock
{
    public static function name(): string
    {
        return 'orillacart/cart-actions';
    }

    protected function settings(array $attributes): array
    {
        return ['show_shop' => ($attributes['showShop'] ?? true) !== false];
    }
}
