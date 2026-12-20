<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Exchange;

use OrillaCart\Catalog\Application\ProductPosts;
use OrillaCart\Catalog\Domain\ProductContent;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryProductContent;
use OrillaCart\Tests\Fixtures\Catalog\ProductPostsContract;
use OrillaCart\Tests\Fixtures\Exchange\InMemoryProductPosts;

/** The tests' products' posts, to the same contract as WordPress's (WordPressProductPostsTest). */
final class InMemoryProductPostsTest extends ProductPostsContract
{
    private InMemoryProductContent $content;
    private InMemoryProductPosts $posts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->posts = new InMemoryProductPosts($this->content = new InMemoryProductContent());
    }

    protected function posts(): ProductPosts
    {
        return $this->posts;
    }

    protected function content(): ProductContent
    {
        return $this->content;
    }
}
