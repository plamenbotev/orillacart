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
        $terms = get_terms(['taxonomy' => ProductCategoryTaxonomy::NAME, 'hide_empty' => false, 'lang' => '']);
        if (!\is_array($terms)) {
            return [];
        }
        $byId = [];
        foreach ($terms as $term) {
            if ($term instanceof \WP_Term) {
                $byId[$term->term_id] = $term;
            }
        }
        $path = static function (\WP_Term $term) use ($byId): string {
            $names = [WordPressProductPosts::name($term)];
            $seen = [$term->term_id => true];
            for ($parent = $term->parent; $parent > 0 && isset($byId[$parent]) && !isset($seen[$parent]); $parent = $byId[$parent]->parent) {
                $seen[$parent] = true;
                array_unshift($names, WordPressProductPosts::name($byId[$parent]));
            }

            return TermNames::path($names);
        };
        $categories = array_map(static fn(\WP_Term $term): CategorySummary => new CategorySummary($term->term_id, WordPressProductPosts::name($term), $term->parent, $path($term), $term->count), array_values($byId));
        usort($categories, static fn(CategorySummary $a, CategorySummary $b): int => strcasecmp($a->path, $b->path));

        return $categories;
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
}
