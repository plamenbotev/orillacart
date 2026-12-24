<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

/**
 * A copy of one of the shop's pages with another arrangement, to look at before customers see it (ArrangedPages): a
 * draft, which only who may edit it can open. It shows the shopper's own cart and account, and takes no order.
 */
final class PageTrial
{
    /** On the copy: the page it is of. */
    public const string OF = '_orillacart_layout_trial_of';

    /** Whether the request shows one. Published by hand, it is a page like any other. */
    public static function isShown(): bool
    {
        $shown = get_queried_object();

        return $shown instanceof \WP_Post && $shown->post_status !== 'publish' && metadata_exists('post', $shown->ID, self::OF);
    }

    /** The one of this page, while customers do not see it. */
    public static function of(int $pageId): ?\WP_Post
    {
        $found = get_posts(['post_type' => 'page', 'post_status' => ['draft', 'pending'], 'meta_key' => self::OF, 'meta_value' => (string) $pageId, 'numberposts' => 1]); // phpcs:ignore WordPress.DB.SlowDBQuery

        return ($found[0] ?? null) instanceof \WP_Post ? $found[0] : null;
    }
}
