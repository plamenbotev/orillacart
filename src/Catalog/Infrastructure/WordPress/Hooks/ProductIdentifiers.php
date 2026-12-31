<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\WordPress\Hooks;

use OrillaCart\Catalog\Domain\Barcode;
use OrillaCart\Catalog\Domain\ProductDetails;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Shared\WordPress\AsHook;

/**
 * What a product is known by outside the shop, for search engines and marketplaces: its barcode (GTIN: EAN,
 * UPC or ISBN, 8 to 14 digits) and the maker's part number (MPN). Post meta the editor sets through the REST API.
 */
#[AsHook('init', priority: 20)]
#[AsHook('rest_pre_insert_' . ProductPostType::NAME, method: 'refuseMistyped', filter: true, arguments: 2)]
final readonly class ProductIdentifiers
{
    public const string GTIN = 'orillacart_gtin';
    public const string MPN = 'orillacart_mpn';

    public static function gtinOf(int $productId): string
    {
        $gtin = get_post_meta($productId, self::GTIN, true);

        return \is_string($gtin) ? $gtin : '';
    }

    public static function mpnOf(int $productId): string
    {
        $mpn = get_post_meta($productId, self::MPN, true);

        return \is_string($mpn) ? $mpn : '';
    }

    public function __invoke(): void
    {
        $edit = static fn(bool $allowed, string $key, int $postId): bool => current_user_can('edit_post', $postId);
        register_post_meta(ProductPostType::NAME, self::GTIN, [
            'type' => 'string',
            'single' => true,
            'default' => '',
            'show_in_rest' => ['schema' => ['type' => 'string', 'pattern' => Barcode::PATTERN]],
            'auth_callback' => $edit,
            'sanitize_callback' => static fn(mixed $value): string => \is_string($value) ? (string) preg_replace('/\D/', '', $value) : '',
        ]);
        register_post_meta(ProductPostType::NAME, self::MPN, [
            'type' => 'string',
            'single' => true,
            'default' => '',
            'show_in_rest' => ['schema' => ['type' => 'string', 'maxLength' => ProductDetails::PART_NUMBER_MOST]],
            'auth_callback' => $edit,
            'sanitize_callback' => static fn(mixed $value): string => \is_string($value) ? mb_substr(sanitize_text_field($value), 0, ProductDetails::PART_NUMBER_MOST) : '',
        ]);
    }

    /** The schema tells a barcode's shape; whether its last digit fits is told here, before the post is written. */
    public function refuseMistyped(mixed $post, mixed $request): mixed
    {
        $meta = $request instanceof \WP_REST_Request ? $request->get_param('meta') : null;
        $barcode = \is_array($meta) && \is_string($meta[self::GTIN] ?? null) ? $meta[self::GTIN] : '';
        if (is_wp_error($post) || $barcode === '' || Barcode::isOne($barcode)) {
            return $post;
        }

        return new \WP_Error(Barcode::REFUSED, \sprintf(__(Barcode::MESSAGE, 'orillacart'), $barcode), ['status' => 422]); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
    }
}
