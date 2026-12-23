<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\BlockMarkup;
use OrillaCart\Shared\WordPress\HoldsBlocks;
use OrillaCart\Storefront\Infrastructure\WordPress\BuyingForm;
use OrillaCart\Storefront\Infrastructure\WordPress\ProductForBlock;
use OrillaCart\Storefront\Infrastructure\WordPress\ProductParts;

/**
 * The form that buys the product, around the blocks the owner arranged in it (design 86): its stock, choices,
 * personalisation, quantity, button and wishlist. A product page whose template holds it shows the product's parts as blocks:
 * the description then comes alone (ProductPanel).
 */
final readonly class AddToCartBlock implements HoldsBlocks
{
    public function __construct(private BuyingForm $form) {}

    public static function name(): string
    {
        return ProductParts::FORM_BLOCK;
    }

    public function layout(): string
    {
        return implode("\n", [
            BlockMarkup::of(ProductStockBlock::name()),
            BlockMarkup::needed(ProductChoicesBlock::name(), ProductPersonalisationBlock::name()),
            BlockMarkup::group('orillacart-add-to-cart__buy', BlockMarkup::of(ProductQuantityBlock::name()) . "\n" . BlockMarkup::needed(AddToCartButtonBlock::name())),
            BlockMarkup::of(ProductWishlistBlock::name()),
        ]);
    }

    public function render(array $attributes, BlockContext $context): string
    {
        $id = ProductForBlock::id($attributes, $context);

        // The blocks inside show the product the form sells, whichever the page is about.
        return $id === null ? '' : $this->form->around($id, fn(): string => $context->about($id, ProductPostType::NAME)->inside($this->layout()));
    }
}
