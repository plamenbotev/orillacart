<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Shipping;

/**
 * Units of one product in a parcel, as customs is told of them; null where the shop says nothing. Since version 74.
 */
final readonly class CustomsGoods
{
    /**
     * @param string      $name          as the shop sells it
     * @param string|null $description   what it is, for customs, in English
     * @param string|null $customsCode   its tariff (HS) code, 6 to 10 digits; a declaration may take fewer of them
     * @param string|null $originCountry where it was made, as two letters
     * @param string      $unitValue     what one is worth: paid for it, after discounts and before tax
     * @param string      $value         what they are worth together; the values of a line's goods add up to what was paid for it
     * @param string|null $unitWeight    of one
     * @param string      $sellerNumber  the shop's number for it: its SKU, or its id where it has none
     * @param string|null $partNumber    the maker's number for it
     * @param string|null $barcode       its GTIN (EAN, UPC or ISBN)
     * @param bool        $noBarcode     the shop says that no barcode exists for it
     */
    public function __construct(
        public int $productId,
        public ?int $variationId,
        public string $name,
        public int $quantity,
        public ?string $description,
        public ?string $customsCode,
        public ?string $originCountry,
        public string $unitValue,
        public string $value,
        public ?string $unitWeight,
        public string $sellerNumber,
        public ?string $partNumber,
        public ?string $barcode,
        public bool $noBarcode,
    ) {}
}
