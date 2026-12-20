<?php

declare(strict_types=1);

namespace OrillaCart\Shared\WordPress;

/**
 * WordPress's object cache after work the database rolled back. What WordPress writes in a transaction of the
 * shop's (an option, a user, a post and their meta) it also puts in its cache, and the cache does not roll back:
 * the rolled-back value was served as saved, and with a persistent cache (Redis, Memcached) for every request after,
 * while a later update_option() of the same value wrote nothing, as the cache said it was there already (PLAN 1137).
 *
 * So when the outermost transaction rolls back after WordPress ran a query in it, the groups such writes keep are
 * let go: this request's copies, and the stored ones group by group where the cache can, the whole cache where it
 * cannot. A rollback in which WordPress ran nothing lets go of nothing, so the shop's expected refusals (stock run
 * out at checkout) cost no cache. Extension tests let go of the same groups after each test (design 69).
 */
final class RolledBackObjectCache
{
    /** What products, customers, terms, options and the shop's own lists keep. */
    public const array GROUPS = ['posts', 'post_meta', 'post-queries', 'terms', 'term_meta', 'term_relationships', 'term-queries', 'options', 'transient', 'counts', 'users', 'user_meta', 'userlogins', 'useremail', 'userslugs', 'user-queries', 'orillacart_listing', 'orillacart_search', 'orillacart_request'];

    /** How many queries WordPress has run so far, to tell later whether it ran any since; null without WordPress. */
    public static function mark(): ?int
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;

        return $wpdb instanceof \wpdb && is_numeric($wpdb->num_queries) ? (int) $wpdb->num_queries : null;
    }

    /**
     * The outermost transaction, begun at the mark, rolled back: lets go of the groups when WordPress ran a query in
     * it, whose answer or write it may have cached.
     */
    public static function rolledBack(?int $mark): void
    {
        if ($mark !== null && self::mark() !== $mark) {
            self::letGo();
        }
    }

    /** Lets go of the groups: this request's copies, and the stored ones of a persistent cache. */
    public static function letGo(): void
    {
        if (wp_using_ext_object_cache()) {
            if (\function_exists('wp_cache_supports') && wp_cache_supports('flush_group')) {
                foreach (self::GROUPS as $group) {
                    wp_cache_flush_group($group);
                }
            } else {
                wp_cache_flush();
            }
        }
        if (\function_exists('wp_cache_supports') && wp_cache_supports('flush_runtime')) {
            wp_cache_flush_runtime();
        } elseif (!wp_using_ext_object_cache()) {
            wp_cache_flush();
        }
    }
}
