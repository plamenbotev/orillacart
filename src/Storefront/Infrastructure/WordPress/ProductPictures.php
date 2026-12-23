<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

use OrillaCart\Catalog\Infrastructure\WordPress\Hooks\ProductGallery;

/**
 * Media library pictures as the product gallery and the script show them: the large picture and a thumbnail.
 *
 * @phpstan-type Picture array{id: int, src: string, srcset: string, sizes: string, alt: string, thumb: string}
 */
final class ProductPictures
{
    /**
     * The product's: its featured image, then its gallery.
     *
     * @return list<Picture>
     */
    public static function of(int $product): array
    {
        return self::images([(int) get_post_thumbnail_id($product), ...ProductGallery::of($product)]);
    }

    /**
     * @param list<int> $ids
     *
     * @return list<Picture>
     */
    public static function images(array $ids): array
    {
        $images = [];
        foreach (array_unique($ids) as $id) {
            $large = $id > 0 ? wp_get_attachment_image_src($id, 'large') : false;
            $thumb = $id > 0 ? wp_get_attachment_image_src($id, 'thumbnail') : false;
            if ($large === false || $thumb === false) {
                continue;
            }
            $alt = get_post_meta($id, '_wp_attachment_image_alt', true);
            $images[] = [
                'id' => $id,
                'src' => $large[0],
                'srcset' => (string) wp_get_attachment_image_srcset($id, 'large'),
                'sizes' => (string) wp_get_attachment_image_sizes($id, 'large'),
                'alt' => \is_string($alt) ? $alt : '',
                'thumb' => $thumb[0],
            ];
        }

        return $images;
    }
}
