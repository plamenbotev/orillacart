<?php

declare(strict_types=1);

namespace OrillaCart\Search\Infrastructure\WordPress;

/**
 * The search index's generation: another at each change to it, so what a search found in one generation is not
 * reused in the next. On a site with a persistent object cache (Redis, Memcached) it is kept there and counted up;
 * on a site without one it is an option, a new random mark at each change, which every request reads with the
 * options WordPress loads anyway. The listings' results are kept by it (design 55, PLAN 1029).
 */
final class IndexChanges
{
    public const string OPTION = 'orillacart_index_generation';
    private const string CACHE_GROUP = 'orillacart_search';
    private const string CACHE_KEY = 'index_generation';

    public static function generation(): int|string
    {
        if (!wp_using_ext_object_cache()) {
            $mark = get_option(self::OPTION);

            return \is_string($mark) ? $mark : 0;
        }
        $generation = wp_cache_get(self::CACHE_KEY, self::CACHE_GROUP);

        return \is_int($generation) ? $generation : 0;
    }

    public static function record(): void
    {
        if (!wp_using_ext_object_cache()) {
            // A mark of its own rather than a count: two requests changing the index at once would count to the same.
            update_option(self::OPTION, bin2hex(random_bytes(8)), true);

            return;
        }
        // add() leaves a generation that is there alone; incr() then counts it up atomically where the cache is shared.
        wp_cache_add(self::CACHE_KEY, 0, self::CACHE_GROUP);
        if (wp_cache_incr(self::CACHE_KEY, 1, self::CACHE_GROUP) === false) {
            $generation = wp_cache_get(self::CACHE_KEY, self::CACHE_GROUP);
            wp_cache_set(self::CACHE_KEY, (\is_int($generation) ? $generation : 0) + 1, self::CACHE_GROUP);
        }
    }
}
