<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Domain;

use OrillaCart\Shared\Domain\TaxCode;

/**
 * What the shop sells a product as. Its name, description and images are the WordPress post's.
 */
final readonly class ProductDetails
{
    public const int MAX_SKU_LENGTH = 64;
    public const int PART_NUMBER_MOST = 70;
    public const string CUSTOMS_CODE = '/^\d{6,10}\z/';
    public const string CUSTOMS_CODE_MESSAGE = 'A customs code has 6 to 10 digits, such as 850440.';
    public const string COUNTRY = '/^[A-Z]{2}\z/';
    public const string COUNTRY_MESSAGE = 'Give the country as its two letters, such as DE.';
    public const int CUSTOMS_DESCRIPTION_MOST = 100;

    /**
     * @param string|null $weight in the shop's weight unit, as a decimal string
     * @param string|null $length in the shop's dimension unit, as are width and height
     * @param int|null    $taxGroupId          null for the shop's default tax group
     * @param int|null    $downloadLimit       how many times a buyer may download each file; null for no limit
     * @param int|null    $downloadExpiryDays  how many days after payment the downloads work; null for always
     * @param int|null    $shippingClassId     the shipping class of the product and its variations; null for none
     * @param Backorders  $backorders          whether it sells on when its counted stock runs out; variations may differ
     * @param int|null    $backorderLimit      how many it may owe at most, as variations do unless they say; null for no limit
     * @param int|null    $lowStockThreshold   the shop hears when a stockroom holds this many or fewer, as of variations
     *                                         unless they say; null for the stockroom's or the shop's
     * @param int|null    $makerId             who made it; null for the maker of its brand or category (ProductSafety)
     * @param int|null    $responsibleId       who answers for it in the EU, over the maker's own; null for the maker's
     * @param SafetyExemption|null $safetyExemption why the EU's product safety rules do not cover it; null when they do
     * @param string|null $customsCode         its tariff (HS) code, 6 to 10 digits, as text: a leading zero counts
     * @param string|null $originCountry       where it was made, ISO 3166-1 alpha-2; not where it is sent from
     * @param string|null $customsDescription  what it is, for customs, in English: "USB-C wall charger, 65 W"
     * @param bool        $noBarcode           no barcode exists for it: said by the shop, not guessed from an empty one
     * @param string|null $taxCode             what tax services call it, over its tax group's; null for the group's
     */
    public function __construct(
        public ProductType $type,
        public Pricing $pricing,
        public ?string $sku = null,
        public bool $taxable = true,
        public ?int $taxGroupId = null,
        public StockMode $stockMode = StockMode::Tracked,
        public bool $purchasable = true,
        public bool $featured = false,
        public ?string $weight = null,
        public ?string $length = null,
        public ?string $width = null,
        public ?string $height = null,
        public ?int $downloadLimit = null,
        public ?int $downloadExpiryDays = null,
        public PriceVisibility $priceVisibility = PriceVisibility::Shop,
        public ?int $shippingClassId = null,
        public Backorders $backorders = Backorders::No,
        public ?int $backorderLimit = null,
        public ?int $lowStockThreshold = null,
        public ?string $taxCode = null,
        public ?int $makerId = null,
        public ?int $responsibleId = null,
        public ?SafetyExemption $safetyExemption = null,
        public ?string $customsCode = null,
        public ?string $originCountry = null,
        public ?string $customsDescription = null,
        public bool $noBarcode = false,
    ) {
        self::validSku($sku);
        self::validCustoms($customsCode, $originCountry, $customsDescription);
        if ($taxCode !== null && preg_match(TaxCode::PATTERN, $taxCode) !== 1) {
            throw new CatalogRuleViolation(TaxCode::MESSAGE, 'orillacart_invalid_tax_code');
        }
        self::validBackorderLimit($backorderLimit);
        self::validLowStockThreshold($lowStockThreshold);
        if (($downloadLimit !== null && $downloadLimit < 1) || ($downloadExpiryDays !== null && $downloadExpiryDays < 1)) {
            throw new CatalogRuleViolation('A download limit and expiry are at least 1, or empty for none.', 'orillacart_invalid_download_terms');
        }
        self::validMeasures(['weight' => $weight, 'length' => $length, 'width' => $width, 'height' => $height]);
    }

    /** The same details at another price, the sale kept. */
    public function withPrice(Pricing $pricing): self
    {
        return clone($this, ['pricing' => $pricing]);
    }

    /**
     * @throws CatalogRuleViolation
     */
    private static function validCustoms(?string $code, ?string $origin, ?string $description): void
    {
        if ($code !== null && preg_match(self::CUSTOMS_CODE, $code) !== 1) {
            throw new CatalogRuleViolation(self::CUSTOMS_CODE_MESSAGE, 'orillacart_invalid_customs_code');
        }
        if ($origin !== null && preg_match(self::COUNTRY, $origin) !== 1) {
            throw new CatalogRuleViolation(self::COUNTRY_MESSAGE, 'orillacart_invalid_origin_country');
        }
        if ($description !== null && (trim($description) === '' || mb_strlen($description) > self::CUSTOMS_DESCRIPTION_MOST)) {
            throw new CatalogRuleViolation('A customs description has 1 to %d characters.', 'orillacart_invalid_customs_description', values: [self::CUSTOMS_DESCRIPTION_MOST]);
        }
    }

    /**
     * @throws CatalogRuleViolation for a limit below one
     */
    public static function validBackorderLimit(?int $limit): void
    {
        if ($limit !== null && $limit < 1) {
            throw new CatalogRuleViolation('A backorder limit is at least 1, or empty for no limit.', 'orillacart_invalid_backorder_limit');
        }
    }

    /**
     * @throws CatalogRuleViolation for a threshold below zero
     */
    public static function validLowStockThreshold(?int $threshold): void
    {
        if ($threshold !== null && $threshold < 0) {
            throw new CatalogRuleViolation('A low stock threshold is 0 or more, or empty for the stockroom\'s or the shop\'s.', 'orillacart_invalid_low_stock_threshold');
        }
    }

    /**
     * @param array<string, ?string> $measures by name; null for none
     *
     * @throws CatalogRuleViolation
     */
    public static function validMeasures(array $measures): void
    {
        foreach ($measures as $name => $value) {
            if ($value !== null && preg_match('/^\d{1,8}(\.\d{1,4})?$/D', $value) !== 1) {
                throw new CatalogRuleViolation('The %s has to be a number of zero or more with up to four decimals.', 'orillacart_invalid_measure', values: [$name]);
            }
        }
    }

    /**
     * @throws CatalogRuleViolation
     */
    public static function validSku(?string $sku): void
    {
        if ($sku !== null && ($sku === '' || mb_strlen($sku) > self::MAX_SKU_LENGTH || trim($sku) !== $sku)) {
            throw new CatalogRuleViolation('A SKU has 1 to %d characters, without spaces at either end.', 'orillacart_invalid_sku', values: [self::MAX_SKU_LENGTH]);
        }
    }
}
