<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Application\ProductPosts;
use OrillaCart\Catalog\Domain\ProductContent;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductBrandTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductTagTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\WordPressProductContent;
use OrillaCart\Catalog\Infrastructure\WordPress\WordPressProductPosts;
use OrillaCart\Platform\WordPress\Languages\WordPressContentLanguages;
use OrillaCart\Tests\Fixtures\Catalog\ProductPostsContract;

/**
 * The products' posts in WordPress, to the same contract as the tests' (InMemoryProductPostsTest). The run's posts
 * go after it, deleted for good, and the terms its changes made, found by its tag.
 */
final class WordPressProductPostsTest extends ProductPostsContract
{
    protected function tearDown(): void
    {
        foreach ($this->madePosts() as $id) {
            wp_delete_post($id, true);
        }
        foreach ([ProductCategoryTaxonomy::NAME, ProductBrandTaxonomy::NAME, ProductTagTaxonomy::NAME] as $taxonomy) {
            $terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false, 'name__like' => $this->tag(), 'fields' => 'ids']);
            foreach (\is_array($terms) ? $terms : [] as $id) {
                wp_delete_term((int) $id, $taxonomy);
            }
        }
    }

    protected function posts(): ProductPosts
    {
        return new WordPressProductPosts();
    }

    protected function content(): ProductContent
    {
        return new WordPressProductContent(new WordPressContentLanguages());
    }
}
