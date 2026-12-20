<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\WordPress;

use OrillaCart\Catalog\Application\AddOnSlices;
use OrillaCart\Catalog\Application\TermNames;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Extension\Catalog\Categories;
use OrillaCart\Extension\Catalog\CategorySummary;

/** The shop's product categories as the extension API gives them to add-ons (design 69); paths as TermNames writes them. */
final readonly class AddOnCategories implements Categories
{
    public function all(): array
    {
        $categories = self::summaries(self::terms());
        usort($categories, static fn(CategorySummary $a, CategorySummary $b): int => strcasecmp($a->path, $b->path));

        return $categories;
    }

    public function slice(int $offset, int $limit): array
    {
        AddOnSlices::refuseOutside($offset, $limit);

        // The database counts the part out: only so many terms are read, whatever the shop holds (PLAN 1187).
        return self::summaries(self::terms($offset, $limit));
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

    /**
     * Every category, or the part of them by id at the offset.
     *
     * @return array<int, \WP_Term> by id
     */
    private static function terms(int $offset = 0, ?int $limit = null): array
    {
        $terms = get_terms($limit === null
            ? ['taxonomy' => ProductCategoryTaxonomy::NAME, 'hide_empty' => false, 'lang' => '']
            : ['taxonomy' => ProductCategoryTaxonomy::NAME, 'hide_empty' => false, 'lang' => '', 'orderby' => 'term_id', 'order' => 'ASC', 'number' => $limit, 'offset' => $offset]);
        $byId = [];
        foreach (\is_array($terms) ? $terms : [] as $term) {
            if ($term instanceof \WP_Term) {
                $byId[$term->term_id] = $term;
            }
        }

        return $byId;
    }

    /**
     * The categories with their paths; a parent not among them is read on its own (WordPress keeps terms read).
     *
     * @param array<int, \WP_Term> $byId
     *
     * @return list<CategorySummary> in the order given
     */
    private static function summaries(array $byId): array
    {
        $given = array_values($byId);
        $parent = static function (int $id) use (&$byId): ?\WP_Term {
            if ($id <= 0) {
                return null;
            }
            if (!isset($byId[$id])) {
                $term = get_term($id, ProductCategoryTaxonomy::NAME);
                if (!$term instanceof \WP_Term) {
                    return null;
                }
                $byId[$id] = $term;
            }

            return $byId[$id];
        };
        $path = static function (\WP_Term $term) use ($parent): string {
            $names = [WordPressProductPosts::name($term)];
            $seen = [$term->term_id => true];
            for ($above = $parent($term->parent); $above !== null && !isset($seen[$above->term_id]); $above = $parent($above->parent)) {
                $seen[$above->term_id] = true;
                array_unshift($names, WordPressProductPosts::name($above));
            }

            return TermNames::path($names);
        };

        return array_map(static fn(\WP_Term $term): CategorySummary => new CategorySummary($term->term_id, WordPressProductPosts::name($term), $term->parent, $path($term), $term->count), $given);
    }
}
