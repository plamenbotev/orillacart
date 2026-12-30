<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\WordPress;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductBrandTaxonomy;
use OrillaCart\Extension\Catalog\Brands;
use OrillaCart\Extension\Catalog\BrandSummary;

/** The shop's brands, for add-ons. */
final readonly class AddOnBrands implements Brands
{
    public function all(): array
    {
        return AddOnTerms::all(ProductBrandTaxonomy::NAME, self::summary(...));
    }

    public function slice(int $offset, int $limit): array
    {
        return AddOnTerms::slice(ProductBrandTaxonomy::NAME, $offset, $limit, self::summary(...));
    }

    private static function summary(int $id, string $name, int $parent, string $path, int $products): BrandSummary
    {
        return new BrandSummary($id, $name, $parent, $path, $products);
    }
}
