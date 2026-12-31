<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Catalog;

/**
 * A product as shoppers see it now, for add-ons reading the catalogue (API 22): today's price before tax, whether
 * it can be bought, and its variations.
 */
final readonly class ProductSummary
{
    /**
     * @param string                       $type         "physical" or "virtual"; one with $variations is sold by them
     * @param string                       $price        today's price before tax and options; for a product with variations, the lowest
     * @param string|null                  $regularPrice the price without the running sale; null when no sale runs
     * @param bool                         $forSale      published, purchasable, its price shown, and something of it available
     * @param int|null                     $available    how many can be sold; null when stock does not limit it
     * @param list<ProductVariationSummary> $variations
     * @param bool|null                    $published   whether shoppers see it, a draft or a trashed one not (API 26; null before)
     * @param list<int>                    $categoryIds the categories it is in, with every one above them (API 59)
     * @param list<int>                    $brandIds    its brands, with every one above them (API 59)
     * @param list<AttributeSummary>       $attributes  every attribute it offers, its sets' and its own, with the options' ids (API 26)
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $type,
        public ?string $sku,
        public string $price,
        public ?string $regularPrice,
        public bool $forSale,
        public ?int $available,
        public bool $onBackorder,
        public array $variations = [],
        public ?bool $published = null,
        public array $attributes = [],
        public array $categoryIds = [],
        public array $brandIds = [],
        /** Its maker, warnings and instructions (API 73; null before). */
        public ?SafetySummary $safety = null,
        /** Its own barcode and the maker's part number, null where it has none; its variations have theirs (API 74). */
        public ?string $barcode = null,
        public ?string $partNumber = null,
        /** What customs is told of it (API 74; null before). */
        public ?CustomsSummary $customs = null,
    ) {}
}
