<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\WordPress\BlockMarkup;

/**
 * One product of a Products block shown as a grid: the blocks inside (Product image, Product title, Product price,
 * any other), drawn for each product as theirs (ProductsListBlock).
 */
final readonly class ProductCardBlock extends ArrangedBlock
{
    public static function name(): string
    {
        return 'orillacart/product-card';
    }

    public function layout(): string
    {
        return implode("\n", [
            '<!-- wp:orillacart/product-image {"saleBadge":false} /-->',
            '<!-- wp:orillacart/product-title {"level":2,"isLink":true} /-->',
            BlockMarkup::of(ProductRatingBlock::name()),
            '<!-- wp:orillacart/product-price {"showTiers":false} /-->',
            BlockMarkup::of(ProductButtonBlock::name()),
        ]);
    }
}
