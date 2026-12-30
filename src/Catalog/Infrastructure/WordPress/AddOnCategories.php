<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\WordPress;

use OrillaCart\Catalog\Application\TermNames;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Extension\Catalog\Categories;
use OrillaCart\Extension\Catalog\CategorySummary;

/** The shop's product categories as the extension API gives them to add-ons (design 69); paths as TermNames writes them. */
final readonly class AddOnCategories implements Categories
{
    public function all(): array
    {
        return AddOnTerms::all(ProductCategoryTaxonomy::NAME, self::summary(...));
    }

    public function slice(int $offset, int $limit): array
    {
        return AddOnTerms::slice(ProductCategoryTaxonomy::NAME, $offset, $limit, self::summary(...));
    }

    public function ensure(string $path): int
    {
        if (TermNames::names($path) === []) {
            throw new \InvalidArgumentException('Name the category: "Lighting > Desk lamps".');
        }
        try {
            return WordPressProductPosts::category($path);
        } catch (\RuntimeException $e) {
            throw new \InvalidArgumentException($e->getMessage(), 0, $e);
        }
    }

    private static function summary(int $id, string $name, int $parent, string $path, int $products): CategorySummary
    {
        return new CategorySummary($id, $name, $parent, $path, $products);
    }
}
