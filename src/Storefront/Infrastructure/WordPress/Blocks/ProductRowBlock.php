<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\WordPress\BlockMarkup;

/**
 * One product of a Products block shown as a list: the blocks inside, drawn for each product as theirs
 * (ProductsListBlock); by default its picture, then its name, stars and short description, then its price and button.
 */
final readonly class ProductRowBlock extends ArrangedBlock
{
    public static function name(): string
    {
        return 'orillacart/product-row';
    }

    public function layout(): string
    {
        return implode("\n", [
            '<!-- wp:orillacart/product-image {"saleBadge":false} /-->',
            BlockMarkup::group('orillacart-product-row-item__text', implode("\n", [
                '<!-- wp:orillacart/product-title {"level":2,"isLink":true} /-->',
                BlockMarkup::of(ProductRatingBlock::name()),
                '<!-- wp:orillacart/product-excerpt {"words":30} /-->',
            ])),
            BlockMarkup::group('orillacart-product-row-item__buy', implode("\n", [
                '<!-- wp:orillacart/product-price {"showTiers":false} /-->',
                BlockMarkup::of(ProductButtonBlock::name()),
            ])),
        ]);
    }
}
