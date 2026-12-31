<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\WordPress\Hooks;

use OrillaCart\Catalog\Application\SafePublishing;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Shared\WordPress\AsHook;
use OrillaCart\Shared\WordPress\Transients;

/**
 * A product the shop asks the maker of (SafePublishing) stays what it was when somebody publishes it, however they do:
 * the block editor hears it as an error, the admin's forms as a notice, and the shop's own writers (ProductPosts)
 * refuse. One already public is left alone.
 */
#[AsHook('rest_pre_insert_' . ProductPostType::NAME, method: 'throughRest', filter: true)]
#[AsHook('wp_insert_post_data', method: 'anyhow', filter: true, arguments: 2)]
#[AsHook('admin_notices', method: 'notice')]
final readonly class KeepUnsafeProductsDrafts
{
    private const string NOTICE = 'orillacart_unsafe_product_';
    private const array PUBLIC = ['publish', 'future'];

    public function __construct(private SafePublishing $publishing) {}

    public function throughRest(mixed $post): mixed
    {
        if (!\is_object($post) || !\in_array($post->post_status ?? null, self::PUBLIC, true)) {
            return $post;
        }
        $id = is_numeric($post->ID ?? null) ? (int) $post->ID : 0;

        return $this->keeps($id) ? new \WP_Error(SafePublishing::REFUSED, __(SafePublishing::MESSAGE, 'orillacart'), ['status' => 422]) : $post; // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
    }

    /**
     * @param array<string, mixed> $data what WordPress is about to write
     * @param array<string, mixed> $sent
     *
     * @return array<string, mixed>
     */
    public function anyhow(array $data, array $sent): array
    {
        if (($data['post_type'] ?? null) !== ProductPostType::NAME || !\in_array($data['post_status'] ?? null, self::PUBLIC, true)) {
            return $data;
        }
        $id = is_numeric($sent['ID'] ?? null) ? (int) $sent['ID'] : 0;
        if (!$this->keeps($id)) {
            return $data;
        }
        $was = $id > 0 ? get_post_status($id) : false;
        $data['post_status'] = \in_array($was, ['draft', 'pending', 'private'], true) ? $was : 'draft';
        if (is_admin() && get_current_user_id() > 0) {
            Transients::keep(self::NOTICE . get_current_user_id(), 1, 5 * MINUTE_IN_SECONDS);
        }

        return $data;
    }

    public function notice(): void
    {
        $key = self::NOTICE . get_current_user_id();
        if (get_current_screen()?->post_type !== ProductPostType::NAME || get_transient($key) === false) {
            return;
        }
        delete_transient($key);
        wp_admin_notice(esc_html__(SafePublishing::MESSAGE, 'orillacart'), ['type' => 'error', 'dismissible' => true]); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
    }

    private function keeps(int $id): bool
    {
        return !\in_array($id > 0 ? get_post_status($id) : false, self::PUBLIC, true) && $this->publishing->refuses($id);
    }
}
