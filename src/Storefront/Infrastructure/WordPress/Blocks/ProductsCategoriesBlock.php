<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\ProductCategories;
use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\BlockDefinition;
use OrillaCart\Storefront\Infrastructure\WordPress\ProductsOnPage;
use OrillaCart\Storefront\Infrastructure\WordPress\ShopLinks;
use OrillaCart\Storefront\Infrastructure\WordPress\ShopListing;

/**
 * Links to the shop's categories, the one shown marked, with those below it or beside it in a second row. Nothing
 * around a Products block that always shows one category.
 */
final readonly class ProductsCategoriesBlock implements BlockDefinition
{
    public function __construct(
        private ShopListing $listing,
        private ProductCategories $categories,
        private ShopLinks $links,
        private ProductsOnPage $page,
        private TemplateRenderer $templates,
    ) {}

    public static function name(): string
    {
        return 'orillacart/products-categories';
    }

    public function render(array $attributes, BlockContext $context): string
    {
        $scope = $this->page->scopeFor($attributes);
        $categories = $scope === null || $scope->ownCategory ? [] : $this->categories->ordered();
        if ($scope === null || $categories === []) {
            return '';
        }
        $choices = $scope->choices($this->listing);
        // A category's link is its own page, keeping only how the shopper sees the products.
        $keep = static fn(string $url): string => $choices['view'] === '' ? $url : add_query_arg('view', $choices['view'], $url);
        // The category chosen and those above it.
        $chosen = (int) $choices['category_id'] > 0 ? (int) $choices['category_id'] : null;
        $path = $chosen === null ? [] : [$chosen, ...array_values(array_map(intval(...), get_ancestors($chosen, ProductCategoryTaxonomy::NAME, 'taxonomy')))];

        return $this->templates->render('storefront/_products_categories.html.twig', [
            'categories' => array_map(static fn(array $term): array => $term + [
                'url' => $keep($term['url']),
                // The one chosen is this page; the one above it holds it.
                'current' => $term['id'] === $chosen ? 'page' : (\in_array($term['id'], $path, true) ? 'true' : ''),
            ], $categories),
            'subcategories' => array_map(static fn(array $term): array => [
                'name' => $term['name'],
                'url' => $keep($term['url']),
                'current' => $term['id'] === $chosen,
            ], $this->second($path)),
            'all_url' => $keep($this->links->pages()['shop'] ?? ShopListing::formUrl()),
            // The whole shop is this page when no category, tag or brand narrows it.
            'all_current' => $chosen === null && $scope->tag === '' && $scope->brand === null && $choices['tag'] === '',
        ]);
    }

    /**
     * The second row: the categories below the one chosen, else those beside it. A category's own page shows those
     * below it as tiles (ProductArchives); the row then repeats nothing.
     *
     * @param list<int> $path the category chosen and those above it
     *
     * @return list<array{id: int, name: string, slug: string, url: string, image_id: int, count: int, children: int}>
     */
    private function second(array $path): array
    {
        $below = $path === [] ? [] : $this->categories->childrenOf($path[0]);
        if ($below !== []) {
            return is_tax(ProductCategoryTaxonomy::NAME) ? [] : $below;
        }

        return \count($path) > 1 ? $this->categories->childrenOf($path[1]) : [];
    }
}
