<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\BlockDefinition;
use OrillaCart\Storefront\Infrastructure\WordPress\ProductsOnPage;
use OrillaCart\Storefront\Infrastructure\WordPress\ShopListing;

/**
 * The shopper's choice between a grid and a list for the Products block it is in, or the page's. Nothing on a page
 * without one.
 */
final readonly class ProductsLayoutsBlock implements BlockDefinition
{
    public function __construct(
        private ShopListing $listing,
        private ProductsOnPage $page,
        private TemplateRenderer $templates,
    ) {}

    public static function name(): string
    {
        return 'orillacart/products-layouts';
    }

    public function render(array $attributes, BlockContext $context): string
    {
        $scope = $this->page->scopeFor($attributes);
        if ($scope === null) {
            return '';
        }
        $choices = $scope->choices($this->listing);

        return $this->templates->render('storefront/_products_layouts.html.twig', [
            'any' => ($attributes['preview'] ?? false) === true || $scope->search($this->listing, $choices)->total > 0,
            'layout' => $scope->shownAs($choices),
            'urls' => [
                'grid' => add_query_arg('view', 'grid', ShopListing::pageUrl(1)),
                'list' => add_query_arg('view', 'list', ShopListing::pageUrl(1)),
            ],
        ]);
    }
}
