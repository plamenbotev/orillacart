<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Domain\ProductContent;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductBrandTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Catalog\Infrastructure\WordPress\Hooks\LinkedProducts;
use OrillaCart\Catalog\Infrastructure\WordPress\Hooks\ProductIdentifiers;
use OrillaCart\Catalog\Infrastructure\WordPress\WordPressProductContent;
use OrillaCart\Platform\WordPress\Languages\WordPressContentLanguages;
use OrillaCart\Tests\Fixtures\Catalog\ProductContentContract;

/**
 * The products' posts in WordPress, to the same contract as the tests' (InMemoryProductContentTest). The run's
 * posts and terms go after it, deleted for good.
 */
final class WordPressProductContentTest extends ProductContentContract
{
    /** @var list<array{int, non-empty-string}> the terms the run made, with their taxonomies */
    private array $terms = [];

    protected function tearDown(): void
    {
        foreach ($this->madePosts() as $id) {
            wp_delete_post($id, true);
        }
        foreach ($this->terms as [$id, $taxonomy]) {
            wp_delete_term($id, $taxonomy);
        }
    }

    public function testACopyKeepsTheLinkedProductsAndWhetherReviewsAreOpenButNotTheBarcode(): void
    {
        $lamp = $this->post('Zz lamp');
        $made = [$lamp];
        try {
            wp_update_post(['ID' => $lamp, 'post_content' => wp_slash('A \\\\ path'), 'comment_status' => 'closed']);
            update_post_meta($lamp, LinkedProducts::UPSELLS, [7]);
            update_post_meta($lamp, ProductIdentifiers::GTIN, '4006381333931');

            $made[] = $copy = $this->content()->copy($lamp);

            self::assertSame(['A \\\\ path', 'closed'], [get_post($copy)?->post_content, get_post($copy)?->comment_status]);
            self::assertSame([7], get_post_meta($copy, LinkedProducts::UPSELLS, true));
            self::assertSame('', ProductIdentifiers::gtinOf($copy), 'its own, as the SKU is');
        } finally {
            foreach ($made as $id) {
                wp_delete_post($id, true);
            }
        }
    }

    protected function content(): ProductContent
    {
        return new WordPressProductContent(new WordPressContentLanguages());
    }

    protected function post(string $title, string $status = 'publish'): int
    {
        $id = wp_insert_post(wp_slash(['post_type' => ProductPostType::NAME, 'post_status' => $status, 'post_title' => $title]), true);
        self::assertIsInt($id);

        return $id;
    }

    protected function category(string $name, ?int $parent = null): int
    {
        return $this->term($name, ProductCategoryTaxonomy::NAME, $parent);
    }

    protected function brand(string $name): int
    {
        return $this->term($name, ProductBrandTaxonomy::NAME, null);
    }

    protected function identify(int $productId, string $barcode, string $partNumber): void
    {
        update_post_meta($productId, ProductIdentifiers::GTIN, $barcode);
        update_post_meta($productId, ProductIdentifiers::MPN, wp_slash($partNumber));
    }

    protected function file(int $productId, array $categories, array $brands): void
    {
        wp_set_object_terms($productId, $categories, ProductCategoryTaxonomy::NAME);
        wp_set_object_terms($productId, $brands, ProductBrandTaxonomy::NAME);
    }

    /** @param non-empty-string $taxonomy */
    private function term(string $name, string $taxonomy, ?int $parent): int
    {
        $made = wp_insert_term($name, $taxonomy, ['parent' => max(0, $parent ?? 0)]);
        self::assertIsArray($made);
        $id = (int) $made['term_id'];
        $this->terms[] = [$id, $taxonomy];

        return $id;
    }
}
