<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application\Dto;

use OrillaCart\Catalog\Domain\AttributeSet;
use OrillaCart\Catalog\Domain\Pricing;
use OrillaCart\Catalog\Domain\Product;
use OrillaCart\Catalog\Domain\ProductDetails;
use OrillaCart\Catalog\Domain\ProductType;
use OrillaCart\Catalog\Domain\StockMode;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Security\Shows;

/**
 * A product's commerce details as the product editor shows them.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class ProductView
{
    /**
     * @param bool                $saved      false until the commerce details are first saved; the view then shows defaults
     * @param list<int>           $setIds
     * @param list<AttributeView> $attributes the product's own attributes
     * @param list<AttributeView> $offered    every attribute the product offers, from its active sets and its own
     * @param list<VariationView> $variations
     * @param list<DownloadView>  $downloads
     */
    public function __construct(
        public int $id,
        public string $name,
        public bool $saved,
        public string $type,
        public string $price,
        public ?SaleView $sale,
        public ?string $sku,
        public bool $taxable,
        public ?int $taxGroupId,
        public string $stockMode,
        public bool $purchasable,
        public bool $featured,
        public ?string $weight,
        public ?string $length,
        public ?string $width,
        public ?string $height,
        public array $setIds,
        public array $attributes,
        public array $offered,
        public array $variations,
        public ?int $downloadLimit = null,
        public ?int $downloadExpiryDays = null,
        public array $downloads = [],
        public string $priceVisibility = 'shop',
        public ?int $shippingClassId = null,
        public string $backorders = 'no',
        /** What it is made of when it is a bundle. */
        public ?BundleView $bundle = null,
        public ?int $backorderLimit = null,
        public ?int $lowStockThreshold = null,
        /** What tax services call it, over its tax group's code. */
        public ?string $taxCode = null,
        /** When its details were last saved, to send back with the next save; null while they never were. */
        public ?string $updatedAt = null,
        /** @var array<string, array<string, mixed>>|null the enabled extensions' fields on it, by extension (design 56); only in one record's view */
        public ?array $extensions = null,
        /** The maker the product itself names; null for its brand's or category's. */
        public ?int $makerId = null,
        /** The responsible person in the EU the product itself names; null for its maker's. */
        public ?int $responsibleId = null,
        /** Why the EU's product safety rules do not cover it; null when they do. */
        public ?string $safetyExemption = null,
        /** Its customs (HS) code. */
        public ?string $customsCode = null,
        /** The country it was made in. */
        public ?string $originCountry = null,
        /** What it is, for customs, in English. */
        public ?string $customsDescription = null,
        /** The shop says that no barcode exists for it. */
        public bool $noBarcode = false,
    ) {}

    /**
     * The same with the extensions' fields on it.
     *
     * @param array<string, array<string, mixed>> $extensions
     */
    public function withExtensions(array $extensions): self
    {
        return clone($this, ['extensions' => $extensions]);
    }

    /**
     * @param (\Closure(int, ?int): string)|null $itemName     names a bundle's products, and their variations by their options
     * @param NameTranslations|null              $translations the attributes' and options' names in other languages
     */
    public static function fromProduct(Product $product, string $name, ?\Closure $itemName = null, ?NameTranslations $translations = null): self
    {
        $bundle = $product->bundle();
        $details = $product->details();

        return new self(
            $product->id(),
            $name,
            true,
            $details->type->value,
            (string) $details->pricing->price(),
            SaleView::fromSale($details->pricing->sale()),
            $details->sku,
            $details->taxable,
            $details->taxGroupId,
            $details->stockMode->value,
            $details->purchasable,
            $details->featured,
            $details->weight,
            $details->length,
            $details->width,
            $details->height,
            array_map(static fn(AttributeSet $set): int => $set->id(), $product->sets()),
            array_map(static fn($attribute): AttributeView => AttributeView::fromAttribute($attribute, $translations), $product->ownAttributes()),
            array_map(static fn($attribute): AttributeView => AttributeView::fromAttribute($attribute, $translations), $product->attributes()),
            array_map(VariationView::fromVariation(...), $product->variations()),
            $details->downloadLimit,
            $details->downloadExpiryDays,
            array_map(DownloadView::fromFile(...), $product->downloads()),
            $details->priceVisibility->value,
            $details->shippingClassId,
            $details->backorders->value,
            $bundle === null ? null : BundleView::fromBundle($bundle, $itemName ?? static fn(int $productId, ?int $variationId): string => '#' . ($variationId ?? $productId)),
            $details->backorderLimit,
            $details->lowStockThreshold,
            $details->taxCode,
            $product->updatedAt(),
            makerId: $details->makerId,
            responsibleId: $details->responsibleId,
            safetyExemption: $details->safetyExemption?->value,
            customsCode: $details->customsCode,
            originCountry: $details->originCountry,
            customsDescription: $details->customsDescription,
            noBarcode: $details->noBarcode,
        );
    }

    /**
     * A product post whose commerce details were never saved.
     */
    public static function unsaved(int $id, string $name): self
    {
        $defaults = new ProductDetails(ProductType::Physical, new Pricing(Money::zero()));

        return new self($id, $name, false, $defaults->type->value, '0', null, null, $defaults->taxable, null, StockMode::Tracked->value, $defaults->purchasable, $defaults->featured, null, null, null, null, [], [], [], []);
    }
}
