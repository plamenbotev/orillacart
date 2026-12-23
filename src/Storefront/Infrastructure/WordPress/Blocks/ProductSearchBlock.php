<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\BlockDefinition;
use OrillaCart\Storefront\Infrastructure\WordPress\ProductsOnPage;
use OrillaCart\Storefront\Infrastructure\WordPress\ShopLinks;
use OrillaCart\Storefront\Infrastructure\WordPress\ShopListing;

/**
 * A product search box: in a Products block it searches that block's products, keeping the shopper's other choices; in
 * a header or a sidebar it sends the words to the shop page, which lists what matches, and shows nothing without one.
 */
final readonly class ProductSearchBlock implements BlockDefinition
{
    public function __construct(
        private ShopLinks $links,
        private ShopListing $listing,
        private ProductsOnPage $page,
        private TemplateRenderer $templates,
    ) {}

    public static function name(): string
    {
        return 'orillacart/product-search';
    }

    public function render(array $attributes, BlockContext $context): string
    {
        $listing = $this->page->listing();
        if ($listing !== null) {
            return $this->templates->render('storefront/_products_search.html.twig', [
                'action' => ShopListing::formUrl(),
                'id' => wp_unique_id('orillacart-products-search-'),
                'search' => $listing->choices['search'],
                'placeholder' => \is_string($attributes['placeholder'] ?? null) ? $attributes['placeholder'] : '',
                'hidden' => $listing->scope->kept($this->listing, $listing->choices, 'q'),
            ]);
        }
        $shop = $this->links->pages()['shop'];
        if ($shop === null) {
            return '';
        }
        $words = $_GET['q'] ?? '';

        return $this->templates->render('storefront/product-search.html.twig', [
            'action' => $shop,
            'search' => \is_string($words) ? sanitize_text_field(wp_unslash($words)) : '',
            'placeholder' => \is_string($attributes['placeholder'] ?? null) && $attributes['placeholder'] !== '' ? $attributes['placeholder'] : __('Search products', 'orillacart'),
        ]);
    }
}
