<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\WordPress;

use OrillaCart\Catalog\Application\Dto\SafetyWords;
use OrillaCart\Catalog\Application\ProductTranslations;
use OrillaCart\Catalog\Application\SafetyPosts;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Catalog\Infrastructure\WordPress\Hooks\SafetyMeta;

/** The products' safety words and pictures in WordPress's posts, many products in one query. */
final readonly class WordPressSafetyPosts implements SafetyPosts
{
    public function __construct(private ProductTranslations $translations) {}

    public function words(int $productId, ?string $locale = null): SafetyWords
    {
        $product = $this->translations->original($productId);
        $shown = $this->translations->shown($product, $locale);
        $warnings = SafetyMeta::warningsOf($shown);
        $files = SafetyMeta::filesOf($shown);
        $files = $files === [] ? SafetyMeta::filesOf($product) : $files;

        return new SafetyWords($warnings === '' ? SafetyMeta::warningsOf($product) : $warnings, array_values(array_filter(array_map(self::file(...), $files), static fn(?array $file): bool => $file !== null)));
    }

    public function published(array $productIds): array
    {
        return $this->having($productIds, []);
    }

    public function withoutPicture(array $productIds): array
    {
        return array_values(array_diff($productIds, $this->having($productIds, [['key' => '_thumbnail_id', 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC']], 'any')));
    }

    public function untranslated(array $productIds): array
    {
        if (!$this->translations->multilingual()) {
            return [];
        }
        $warned = $this->having($productIds, [['key' => SafetyMeta::WARNINGS, 'value' => '', 'compare' => '!=']], 'any');

        return array_values(array_filter($warned, fn(int $id): bool => array_any($this->translations->translationsOf($id), static fn(int $translation): bool => get_post_status($translation) === 'publish' && SafetyMeta::warningsOf($translation) === '')));
    }

    /**
     * @param list<int>                         $ids
     * @param list<array<string, string|int>>   $meta
     *
     * @return list<int> those of the ids with this status and meta, in the order given
     */
    private function having(array $ids, array $meta, string $status = 'publish'): array
    {
        $found = [];
        foreach (array_chunk($ids, 1000) as $some) {
            $posts = get_posts([
                'post_type' => ProductPostType::NAME,
                'post_status' => $status,
                'post__in' => $some,
                'posts_per_page' => -1,
                'fields' => 'ids',
                'orderby' => 'none',
                'meta_query' => $meta,
                // Every language: Polylang's posts of all of them, WPML's filters off.
                'lang' => '',
                'suppress_filters' => true,
            ]);
            foreach ($posts as $id) {
                $found[is_numeric($id) ? (int) $id : 0] = true;
            }
        }

        return array_values(array_filter($ids, static fn(int $id): bool => isset($found[$id])));
    }

    /** @return array{name: string, url: string}|null */
    private static function file(int $id): ?array
    {
        $url = wp_get_attachment_url($id);
        $title = get_post_field('post_title', $id, 'raw');

        return $url === false ? null : ['name' => \is_string($title) && $title !== '' ? $title : wp_basename($url), 'url' => $url];
    }
}
