<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\HoldsBlocks;
use OrillaCart\Storefront\Infrastructure\WordPress\ProductsOnPage;

/**
 * What a Products block shows while it finds no products: any blocks the owner likes; by default words that say so.
 */
final readonly class ProductsNoneBlock implements HoldsBlocks
{
    public function __construct(private ProductsOnPage $page) {}

    public static function name(): string
    {
        return 'orillacart/products-none';
    }

    public function layout(): string
    {
        return \sprintf(
            '<!-- wp:paragraph {"className":"orillacart-empty"} -->
<p class="orillacart-empty">%s</p>
<!-- /wp:paragraph -->',
            esc_html__('There are no products to show.', 'orillacart'),
        );
    }

    public function render(array $attributes, BlockContext $context): string
    {
        $listing = $this->page->listing();

        // Its place stays while there are products: the next choice may leave none.
        return $listing === null ? '' : \sprintf('<div data-orillacart-region="products-none" role="status">%s</div>', $listing->products === [] ? $context->inside($this->layout()) : '');
    }
}
