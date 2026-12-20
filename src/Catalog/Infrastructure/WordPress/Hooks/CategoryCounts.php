<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\WordPress\Hooks;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Shared\WordPress\AsHook;
use OrillaCart\Shared\WordPress\Transients;

/**
 * How many published products each category has, those of the categories below it counted with its own, a product
 * in two of them once. WordPress counts them by reading the categories of every product, at every view of a
 * list of categories (PLAN 1030: 45 ms at 20 000 products); kept here until a category changes or a product's
 * categories do, which WordPress tells by clearing its own memory of the terms, and for a day at most.
 */
#[AsHook('clean_term_cache', method: 'forget', arguments: 2)]
final readonly class CategoryCounts
{
    private const string TRANSIENT = 'orillacart_category_counts';

    /**
     * @param list<int> $termIds
     *
     * @return array<int, int> the count of each
     */
    public static function of(array $termIds): array
    {
        $kept = get_transient(self::TRANSIENT);
        $counts = [];
        foreach (\is_array($kept) ? $kept : [] as $id => $count) {
            if (\is_int($id) && \is_int($count)) {
                $counts[$id] = $count;
            }
        }
        // A category not among them (one of another language, where a plugin lists each language's own): counted
        // with the ones asked for, and kept beside the rest.
        if (array_diff($termIds, array_keys($counts)) !== []) {
            $terms = get_terms(['taxonomy' => ProductCategoryTaxonomy::NAME, 'hide_empty' => false, 'pad_counts' => true]);
            foreach (\is_array($terms) ? $terms : [] as $term) {
                if ($term instanceof \WP_Term) {
                    $counts[$term->term_id] = $term->count;
                }
            }
            Transients::keep(self::TRANSIENT, $counts, DAY_IN_SECONDS);
        }

        return array_intersect_key($counts, array_flip($termIds));
    }

    public function forget(mixed $ids, mixed $taxonomy): void
    {
        if ($taxonomy === ProductCategoryTaxonomy::NAME) {
            delete_transient(self::TRANSIENT);
        }
    }
}
