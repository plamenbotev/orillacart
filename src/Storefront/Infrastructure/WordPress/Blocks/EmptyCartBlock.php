<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\HoldsBlocks;
use OrillaCart\Storefront\Infrastructure\WordPress\ShopLinks;

/**
 * What the Cart block shows while the cart is empty: any blocks the owner likes; by default words that say so and
 * the way to the shop.
 */
final readonly class EmptyCartBlock implements HoldsBlocks
{
    public function __construct(private ShopLinks $links) {}

    public static function name(): string
    {
        return 'orillacart/empty-cart';
    }

    public function layout(): string
    {
        $shop = $this->links->pages()['shop'];

        return \sprintf(
            '<!-- wp:paragraph {"className":"orillacart-empty"} -->
<p class="orillacart-empty">%s</p>
<!-- /wp:paragraph -->',
            esc_html__('Your cart is empty.', 'orillacart'),
        ) . ($shop === null ? '' : \sprintf(
            '
<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="%s">%s</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons -->',
            esc_url($shop),
            esc_html__('Go to the shop', 'orillacart'),
        ));
    }

    public function render(array $attributes, BlockContext $context): string
    {
        return $context->inside($this->layout());
    }
}
