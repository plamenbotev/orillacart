<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Catalog;

/**
 * A product an add-on makes or changes (API 26): what it gives is set, what it leaves null stays as it is (or the
 * shop's default, for a new product). Amounts are decimal strings ("19.90"); texts take the HTML a post may hold,
 * cleaned as for an author without unfiltered HTML.
 */
final readonly class ProductDraft
{
    /**
     * @param string|null                $type         physical or virtual
     * @param string|null                $salePrice    the sale price, running from now; "" ends the sale
     * @param list<string>|null          $categories   each as its path, "Lighting > Desk lamps", a name's own >, | or \ written \>, \| or \\; missing ones are made with their parents
     * @param list<string>|null          $tags
     * @param int|null                   $stock        the level in the shop's first stockroom
     * @param array<int, int>|null       $stockrooms   levels by stockroom id, over $stock
     * @param string|null                $stockMode    tracked, always_available (never runs out) or unavailable
     * @param list<AttributeDraft>|null  $attributes   the product's own attributes, in order; replaces those it had, keeping the ids of those named alike
     * @param list<int>|null             $attributeSetIds the attribute sets whose attributes it offers
     * @param int|null                   $makerId      who made it, by Makers; 0 for its brand's, category's or the shop's (API 73)
     * @param int|null                   $responsibleId who answers for it in the EU, over its maker's own; 0 for that one (API 73)
     * @param string|null                $safetyExemption why the EU's product safety rules do not cover it, such as "food"; "" when they do (API 73)
     * @param string|null                $safetyWarnings the warnings its page shows, as plain text (API 73)
     * @param string|null                $barcode      its GTIN (EAN, UPC or ISBN), whose last digit is checked; "" for none (API 74)
     * @param string|null                $partNumber   the maker's number for it; "" for none (API 74)
     * @param bool|null                  $noBarcode    no barcode exists for it, which customs is told (API 74)
     * @param string|null                $customsCode  its tariff (HS) code, 6 to 10 digits; "" for none (API 74)
     * @param string|null                $originCountry where it was made, as two letters; "" for none (API 74)
     * @param string|null                $customsDescription what it is, for customs, in English; "" for none (API 74)
     */
    public function __construct(
        public ?string $name = null,
        public ?string $price = null,
        public ?string $type = null,
        public ?string $sku = null,
        public ?string $salePrice = null,
        public ?string $description = null,
        public ?string $shortDescription = null,
        public ?array $categories = null,
        public ?array $tags = null,
        public ?int $stock = null,
        public ?array $stockrooms = null,
        public ?string $stockMode = null,
        public ?string $weight = null,
        public ?bool $featured = null,
        public ?array $attributes = null,
        public ?array $attributeSetIds = null,
        public ?int $makerId = null,
        public ?int $responsibleId = null,
        public ?string $safetyExemption = null,
        public ?string $safetyWarnings = null,
        public ?string $barcode = null,
        public ?string $partNumber = null,
        public ?bool $noBarcode = null,
        public ?string $customsCode = null,
        public ?string $originCountry = null,
        public ?string $customsDescription = null,
    ) {}
}
