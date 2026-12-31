<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

/**
 * What a product's page shows beside its name and description, as blocks: the one owner of it for the plugin's block
 * templates (ProductTemplate) and for the pages of classic themes (ProductPanel).
 */
final class ProductPageLayout
{
    /** What it costs, what it is and the way to buy it. */
    public const string DETAILS = <<<'HTML'
        <!-- wp:orillacart/product-price /-->
        <!-- wp:orillacart/product-promotions /-->
        <!-- wp:orillacart/product-excerpt /-->
        <!-- wp:orillacart/product-contents /-->
        <!-- wp:orillacart/product-sku /-->
        <!-- wp:orillacart/add-to-cart /-->
        <!-- wp:orillacart/product-back-in-stock /-->
        <!-- wp:orillacart/product-downloads /-->
        <!-- wp:orillacart/delivery-estimate /-->
        HTML;

    /** Who made it and its warnings, the products beside it, and the reviews. */
    public const string AFTER = <<<'HTML'
        <!-- wp:orillacart/product-safety {"align":"wide"} /-->
        <!-- wp:orillacart/related-products {"kind":"upsells","align":"wide"} /-->
        <!-- wp:orillacart/related-products {"align":"wide"} /-->
        <!-- wp:orillacart/recently-viewed {"align":"wide"} /-->
        <!-- wp:orillacart/product-reviews /-->
        HTML;

    /**
     * Under the description on the page of a classic theme, which shows the name and the large picture itself: the
     * thumbnails, and all the rest.
     */
    public const string UNDER_DESCRIPTION = <<<'HTML'
        <!-- wp:orillacart/product-gallery {"showMain":false} /-->
        <!-- wp:orillacart/product-rating /-->
        HTML . "\n" . self::DETAILS . "\n" . self::AFTER;
}
