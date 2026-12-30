<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\WordPress;

use OrillaCart\Catalog\Application\AddOnSlices;
use OrillaCart\Catalog\Application\TermNames;

/** The categories or the brands for add-ons: each with its path, whole or a part at a time. */
final class AddOnTerms
{
    /**
     * All of them by path.
     *
     * @template T
     *
     * @param \Closure(int, string, int, string, int): T $summary makes one of its id, name, parent, path and products
     *
     * @return list<T>
     */
    public static function all(string $taxonomy, \Closure $summary): array
    {
        $terms = self::summaries($taxonomy, self::terms($taxonomy), static fn(int $id, string $name, int $parent, string $path, int $products): array => [$path, $summary($id, $name, $parent, $path, $products)]);
        usort($terms, static fn(array $a, array $b): int => strcasecmp($a[0], $b[0]));

        return array_column($terms, 1);
    }

    /**
     * A part of them, by id. The database counts the part out: only so many terms are read, whatever the shop holds (PLAN 1187).
     *
     * @template T
     *
     * @param \Closure(int, string, int, string, int): T $summary
     *
     * @return list<T>
     */
    public static function slice(string $taxonomy, int $offset, int $limit, \Closure $summary): array
    {
        AddOnSlices::refuseOutside($offset, $limit);

        return self::summaries($taxonomy, self::terms($taxonomy, $offset, $limit), $summary);
    }

    /**
     * Every term, or the part of them by id at the offset.
     *
     * @return array<int, \WP_Term> by id
     */
    private static function terms(string $taxonomy, int $offset = 0, ?int $limit = null): array
    {
        $terms = get_terms($limit === null
            ? ['taxonomy' => $taxonomy, 'hide_empty' => false, 'lang' => '']
            : ['taxonomy' => $taxonomy, 'hide_empty' => false, 'lang' => '', 'orderby' => 'term_id', 'order' => 'ASC', 'number' => $limit, 'offset' => $offset]);
        $byId = [];
        foreach (\is_array($terms) ? $terms : [] as $term) {
            if ($term instanceof \WP_Term) {
                $byId[$term->term_id] = $term;
            }
        }

        return $byId;
    }

    /**
     * The terms with their paths; a parent not among them is read on its own (WordPress keeps terms read).
     *
     * @template T
     *
     * @param array<int, \WP_Term>                        $byId
     * @param \Closure(int, string, int, string, int): T $summary
     *
     * @return list<T> in the order given
     */
    private static function summaries(string $taxonomy, array $byId, \Closure $summary): array
    {
        $given = array_values($byId);
        $parent = static function (int $id) use (&$byId, $taxonomy): ?\WP_Term {
            if ($id <= 0) {
                return null;
            }
            if (!isset($byId[$id])) {
                $term = get_term($id, $taxonomy);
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

        return array_map(static fn(\WP_Term $term): mixed => $summary($term->term_id, WordPressProductPosts::name($term), $term->parent, $path($term), $term->count), $given);
    }
}
