<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductBrandTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductTagTaxonomy;
use OrillaCart\Platform\WordPress\Languages\OneLanguage;
use OrillaCart\Search\Application\IndexProducts;
use OrillaCart\Search\Application\ProductTexts;
use OrillaCart\Search\Infrastructure\WordPress\WordPressProductTexts;
use OrillaCart\Tests\Fixtures\Search\ProductPost;
use OrillaCart\Tests\Fixtures\Search\ProductTextsContract;

/** The products' words as the site keeps them, to the same contract as the tests' (FixedProductTextsTest). */
final class WordPressProductTextsTest extends ProductTextsContract
{
    use ContractInMySql;

    /** @var list<int> the posts the test made */
    private array $posts = [];

    protected function setUp(): void
    {
        $this->clean();
    }

    protected function tearDown(): void
    {
        foreach ($this->posts as $post) {
            wp_delete_post($post, true);
        }
        $this->clean();
        // What saving and deleting the products queued and logged.
        if ($this->posts !== []) {
            $in = implode(', ', array_fill(0, \count($this->posts), '%s'));
            $this->deleteOwn('jobs', "type = %s AND unique_key IN ({$in})", IndexProducts::TYPE, ...array_map(strval(...), $this->posts));
            $this->deleteOwn('change_log', "path IN ({$in})", ...array_map(static fn(int $post): string => "/products/{$post}", $this->posts));
        }
    }

    protected function productTexts(): ProductTexts
    {
        return new WordPressProductTexts(new OneLanguage());
    }

    protected function post(ProductPost $post): int
    {
        $id = wp_insert_post(wp_slash([
            'post_type' => $post->product ? ProductPostType::NAME : 'page',
            'post_title' => $post->title,
            'post_status' => $post->status,
            'post_password' => $post->password,
            'post_excerpt' => $post->excerpt,
            'post_content' => $post->content,
            'menu_order' => $post->menuOrder,
            'post_date' => $post->publishedAt,
            'post_date_gmt' => $post->publishedAt,
        ]), true);
        self::assertIsInt($id);
        $this->posts[] = $id;
        $this->file($id, ProductCategoryTaxonomy::NAME, $post->categories);
        $this->file($id, ProductBrandTaxonomy::NAME, array_map(static fn(string $brand): array => [$brand], $post->brands));
        $this->file($id, ProductTagTaxonomy::NAME, array_map(static fn(string $tag): array => [$tag], $post->tags));

        return $id;
    }

    /** @param list<list<string>> $paths the names from the top down */
    private function file(int $post, string $taxonomy, array $paths): void
    {
        $leaves = [];
        foreach ($paths as $path) {
            $parent = 0;
            foreach ($path as $name) {
                $found = term_exists($name, $taxonomy, $parent);
                $term = \is_array($found) ? $found : wp_insert_term($name, $taxonomy, ['parent' => $parent]);
                self::assertIsArray($term);
                $parent = max(0, (int) $term['term_id']);
            }
            $leaves[] = $parent;
        }
        if ($leaves !== []) {
            self::assertIsArray(wp_set_object_terms($post, $leaves, $taxonomy));
        }
    }

    /** The terms the contract names, made by this test or left by one cut off. */
    private function clean(): void
    {
        foreach ([ProductCategoryTaxonomy::NAME, ProductBrandTaxonomy::NAME, ProductTagTaxonomy::NAME] as $taxonomy) {
            $terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false, 'name__like' => self::PREFIX, 'fields' => 'ids']);
            foreach (\is_array($terms) ? $terms : [] as $term) {
                wp_delete_term((int) $term, $taxonomy);
            }
        }
    }
}
