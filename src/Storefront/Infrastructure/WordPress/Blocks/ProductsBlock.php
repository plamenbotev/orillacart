<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\BlockMarkup;
use OrillaCart\Shared\WordPress\HoldsBlocks;
use OrillaCart\Storefront\Infrastructure\WordPress\ListingScope;
use OrillaCart\Storefront\Infrastructure\WordPress\ProductParts;
use OrillaCart\Storefront\Infrastructure\WordPress\ProductsOnPage;
use OrillaCart\Storefront\Infrastructure\WordPress\ShopListing;
use OrillaCart\Storefront\Infrastructure\WordPress\ShownListing;

/**
 * The shop: published products, which visitors narrow by category, tag, words, brand, the shop's filters, price and
 * stock, and sort; on a category's, tag's or brand's own page, that one's products. It finds them in the search
 * index, and the blocks inside it show them and the choices, as the owner arranged them (design 86). The query string
 * carries the choices (ShopListing), so pages can be linked and work without the script.
 */
final readonly class ProductsBlock implements HoldsBlocks
{
    public function __construct(
        private ShopListing $listing,
        private ProductParts $parts,
        private ProductsOnPage $page,
    ) {}

    public static function name(): string
    {
        return ProductsOnPage::PRODUCTS;
    }

    public function layout(): string
    {
        return implode("\n", [
            BlockMarkup::of(ProductsCategoriesBlock::name()),
            BlockMarkup::group('orillacart-products__choices', BlockMarkup::of(ProductSearchBlock::name(), ProductsSortBlock::name())),
            BlockMarkup::of(ProductFiltersBlock::name()),
            BlockMarkup::group('orillacart-products__bar', BlockMarkup::of(ProductsCountBlock::name(), ProductsLayoutsBlock::name())),
            BlockMarkup::of(
                ProductsListBlock::name(),
                ProductsNoneBlock::name(),
                ProductsPaginationBlock::name(),
            ),
        ]);
    }

    public function render(array $attributes, BlockContext $context): string
    {
        // A block elsewhere on the page that counts the filters' values does so in this one search.
        $scope = ListingScope::of($attributes, ProductsOnPage::counts($context->innerBlocks) || ($this->page->scope()->facets ?? false));
        $choices = $scope->choices($this->listing);
        $found = $scope->search($this->listing, $choices, ($choices['page'] - 1) * $scope->perPage, $scope->perPage)->ids;
        // Their cards are read at once; one not for show, such as a draft, has none.
        $this->parts->warm($found);
        $products = array_values(array_filter($found, fn(int $id): bool => $this->parts->card($id) !== null));
        $columns = max(1, min(6, \is_int($attributes['columns'] ?? null) ? $attributes['columns'] : 3));

        return $this->page->during(new ShownListing($scope, $choices, $products), fn(): string => \sprintf(
            '<div class="orillacart-products" style="--orillacart-columns: %d">%s</div>',
            $columns,
            $context->inside($this->layout()),
        ));
    }
}
