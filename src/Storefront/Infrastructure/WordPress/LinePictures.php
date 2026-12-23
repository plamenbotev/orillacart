<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

use OrillaCart\Cart\Application\Dto\CartLineView;
use OrillaCart\Checkout\Application\Dto\CheckoutLineView;
use OrillaCart\Ordering\Application\Dto\OrderLineView;

/**
 * The small pictures beside what is bought, in the cart, the checkout and an order: the variation's own, else its
 * product's. They repeat the name beside them, so they are read out as nothing.
 */
final class LinePictures
{
    /**
     * @param list<CartLineView|CheckoutLineView|OrderLineView> $lines
     *
     * @return list<string> an img each, in the order of the lines; '' for one without a picture
     */
    public static function of(array $lines): array
    {
        $ids = [];
        foreach ($lines as $line) {
            array_push($ids, ...array_filter([$line->productId, $line->variationId], static fn(?int $id): bool => $id !== null && $id > 0));
        }
        if ($ids !== []) {
            _prime_post_caches(array_values(array_unique($ids)), false, true);
        }
        $pictures = array_map(self::picture(...), $lines);
        $shown = array_values(array_unique(array_filter($pictures, static fn(int $picture): bool => $picture > 0)));
        if ($shown !== []) {
            _prime_post_caches($shown, false, true);
        }

        return array_map(static fn(int $picture): string => $picture === 0 ? '' : wp_get_attachment_image($picture, 'thumbnail', false, ['class' => 'orillacart-line__image', 'alt' => '', 'loading' => 'lazy']), $pictures);
    }

    private static function picture(CartLineView|CheckoutLineView|OrderLineView $line): int
    {
        foreach ([$line->variationId, $line->productId] as $id) {
            $picture = $id === null || $id === 0 ? 0 : (int) get_post_thumbnail_id($id);
            if ($picture > 0) {
                return $picture;
            }
        }

        return 0;
    }
}
